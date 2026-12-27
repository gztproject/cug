#!/usr/bin/env python3
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Signs in to CUG like an app does, then lists, downloads or publishes. Needs only Python 3.9.

It is an example of the steps in docs/api.md and a way to try a server. It needs a client of its
own, because the one of the phone app only leads back to the phone. Create it once on the server:

    docker compose exec app php bin/console league:oauth2-server:create-client \\
        "api-client.py" cug-script --public --redirect-uri=http://127.0.0.1/callback \\
        --grant-type=authorization_code --grant-type=refresh_token \\
        --scope=library.read --scope=library.publish

Then, on a computer with a browser:

    scripts/api-client.py https://cug.example.org venues skofja loka
    scripts/api-client.py https://cug.example.org venue VENUE_ID
    scripts/api-client.py https://cug.example.org download PATCH_ID rig.u512venue
    scripts/api-client.py https://cug.example.org publish PATCH_ID rig.u512venue --base 3 --note "Premaknjen spot"
    scripts/api-client.py https://cug.example.org create SPACE_ID rig.u512venue

It keeps no tokens, and signs out when it is done.
"""

import argparse
import base64
import hashlib
import http.server
import json
import pathlib
import secrets
import sys
import urllib.error
import urllib.parse
import urllib.request
import uuid
import webbrowser

CLIENT = "cug-script"


class Refused(Exception):
    def __init__(self, status, problem):
        super().__init__(problem.get("detail") or problem.get("error_description") or f"HTTP {status}")
        self.status = status
        self.problem = problem


def request(url, method="GET", token=None, data=None, headers=None):
    headers = dict(headers or {})
    if token:
        headers["Authorization"] = "Bearer " + token
    try:
        with urllib.request.urlopen(urllib.request.Request(url, data, headers, method=method), timeout=60) as answer:
            return answer.status, answer.read()
    except urllib.error.HTTPError as error:
        body = error.read()
        try:
            problem = json.loads(body)
        except ValueError:
            problem = {}
        raise Refused(error.code, problem) from None


def sign_in(server, scope, show):
    """Authorization code with PKCE. The browser comes back to a port that is only open here and now."""
    verifier = secrets.token_urlsafe(48)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
    state = secrets.token_urlsafe(16)
    answer = {}

    class Callback(http.server.BaseHTTPRequestHandler):
        def do_GET(self):
            address = urllib.parse.urlsplit(self.path)
            query = dict(urllib.parse.parse_qsl(address.query))
            # Anything on this computer can call the port. Only the answer with our state counts.
            if address.path != "/callback" or not secrets.compare_digest(query.get("state", ""), state):
                self.send_error(404)
                return
            answer.update(query)
            self.send_response(200)
            self.send_header("Content-Type", "text/plain; charset=utf-8")
            self.end_headers()
            self.wfile.write("Lahko zapreš ta zavihek. You can close this tab.\n".encode())

        def log_message(self, *arguments):
            pass

    with http.server.HTTPServer(("127.0.0.1", 0), Callback) as listener:
        redirect = f"http://127.0.0.1:{listener.server_port}/callback"
        url = server["authorization_endpoint"] + "?" + urllib.parse.urlencode({
            "response_type": "code",
            "client_id": CLIENT,
            "redirect_uri": redirect,
            "scope": scope,
            "state": state,
            "code_challenge": challenge,
            "code_challenge_method": "S256",
        })
        print("Sign in here:", url, file=sys.stderr, flush=True)
        if show:
            webbrowser.open(url)
        while not answer:
            listener.handle_request()

    if "code" not in answer:
        raise SystemExit("Not allowed: " + answer.get("error", "no answer"))
    _, tokens = request(server["token_endpoint"], "POST", data=urllib.parse.urlencode({
        "grant_type": "authorization_code",
        "client_id": CLIENT,
        "redirect_uri": redirect,
        "code": answer["code"],
        "code_verifier": verifier,
        "device_name": "api-client.py",
    }).encode())
    return json.loads(tokens)["access_token"]


def form(path, fields):
    """The file and the fields as multipart/form-data."""
    boundary = uuid.uuid4().hex
    parts = [f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode() for name, value in fields.items() if value is not None]
    parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="file"; filename="patch.u512venue"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode())
    return b"".join(parts) + path.read_bytes() + f"\r\n--{boundary}--\r\n".encode(), {
        "Content-Type": "multipart/form-data; boundary=" + boundary,
        # An app keeps this and sends it again with the same request if no answer comes.
        "Idempotency-Key": str(uuid.uuid4()),
    }


def show(data):
    print(json.dumps(data, ensure_ascii=False, indent=2))


def run(options, api, token):
    if options.command == "venues":
        cursor = ""
        while cursor is not None:
            _, page = request(f"{api}/venues?" + urllib.parse.urlencode({"q": " ".join(options.words), "cursor": cursor}), token=token)
            page = json.loads(page)
            for venue in page["items"]:
                print(venue["id"], venue["name"], venue["city"] or "", sep="  ")
            cursor = page["next_cursor"]
    elif options.command == "venue":
        show(json.loads(request(f"{api}/venues/{options.id}", token=token)[1]))
    elif options.command == "download":
        patch = json.loads(request(f"{api}/patches/{options.id}", token=token)[1])
        revision = patch["newest_revision"]
        _, contents = request(f"{api}/patches/{options.id}/revisions/{revision['number']}/file", token=token)
        if hashlib.sha256(contents).hexdigest() != revision["sha256"]:
            raise SystemExit("The file arrived damaged.")
        # Never replaces a file that is there.
        with options.file.open("xb") as file:
            file.write(contents)
        print(f"{patch['name']}, revision {revision['number']}, {len(contents)} bytes: {options.file}")
    elif options.command == "publish":
        body, headers = form(options.file, {"base_revision": options.base, "note": options.note})
        status, revision = request(f"{api}/patches/{options.id}/revisions", "POST", token, body, headers)
        print("Published:" if status == 201 else "Already there:")
        show(json.loads(revision))
    elif options.command == "create":
        body, headers = form(options.file, {"note": options.note})
        show(json.loads(request(f"{api}/spaces/{options.id}/patches", "POST", token, body, headers)[1]))


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("server", help="address of the server, such as https://cug.example.org")
    parser.add_argument("--no-browser", action="store_true", help="only print the address to sign in at")
    commands = parser.add_subparsers(dest="command", required=True)
    commands.add_parser("venues").add_argument("words", nargs="*")
    commands.add_parser("venue").add_argument("id", type=uuid.UUID)
    for name in ("download", "publish", "create"):
        command = commands.add_parser(name)
        command.add_argument("id", type=uuid.UUID)
        command.add_argument("file", type=pathlib.Path)
        if name != "download":
            command.add_argument("--note")
        if name == "publish":
            command.add_argument("--base", type=int, required=True, help="number of the revision that the file was made from")
    options = parser.parse_args()

    try:
        server = json.loads(request(options.server.rstrip("/") + "/.well-known/cug")[1])
        if "v1" not in server["api_versions"]:
            raise SystemExit("This server doesn't speak version 1 of the API.")
        scope = "library.read library.publish" if options.command in ("publish", "create") else "library.read"
        token = sign_in(server, scope, not options.no_browser)
        try:
            run(options, server["api_url"], token)
        finally:
            request(server["api_url"] + "/me/device", "DELETE", token)
    except Refused as refused:
        if refused.status == 409:
            show(refused.problem["newest"])
        raise SystemExit(f"Refused ({refused.status}): {refused}") from None
    except (urllib.error.URLError, FileExistsError) as error:
        raise SystemExit(str(error)) from None


if __name__ == "__main__":
    main()
