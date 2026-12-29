#!/usr/bin/env python3
# SPDX-License-Identifier: AGPL-3.0-or-later
"""
Uses the throwaway site of scripts/check-backup.sh as somebody would in a browser.

  check-backup-site.py put  <site> <email> <password> <file>   signs in, adds a venue and uploads the file to it
  check-backup-site.py look <site> <email> <password>          signs in and looks whether the venue is there

It fills in forms as they come, with whatever they already hold, so a new field doesn't break it.
"""
import html.parser
import http.cookiejar
import sys
import urllib.parse
import urllib.request
import uuid

VENUE = 'Dvorana za preizkus varnostne kopije'


class Forms(html.parser.HTMLParser):
    """The forms of a page, each with what a browser would send if nobody touched it."""

    def __init__(self):
        super().__init__()
        self.forms, self.form, self.select, self.text = [], None, None, None

    def handle_starttag(self, tag, attrs):
        given = dict(attrs)
        if tag == 'form':
            self.form = {'name': given.get('name', ''), 'action': given.get('action', ''), 'fields': []}
            self.forms.append(self.form)
        elif self.form is None or 'name' not in given and tag != 'option':
            return
        elif tag == 'input':
            kind = given.get('type', 'text')
            if kind in ('checkbox', 'radio'):
                if 'checked' in given:
                    self.form['fields'].append((given['name'], given.get('value', 'on')))
            elif kind not in ('file', 'submit', 'button', 'image', 'reset'):
                self.form['fields'].append((given['name'], given.get('value') or ''))
        elif tag == 'select':
            self.select = {'name': given['name'], 'first': None, 'chosen': None}
        elif tag == 'option' and self.select is not None:
            value = given.get('value') or ''
            self.select['first'] = value if self.select['first'] is None else self.select['first']
            self.select['chosen'] = value if 'selected' in given else self.select['chosen']
        elif tag == 'textarea':
            self.text = [given['name'], '']

    def handle_data(self, data):
        if self.text is not None:
            self.text[1] += data

    def handle_endtag(self, tag):
        if tag == 'form':
            self.form = None
        elif tag == 'select' and self.select is not None:
            chosen = self.select['chosen'] if self.select['chosen'] is not None else self.select['first']
            if self.form is not None and chosen is not None:
                self.form['fields'].append((self.select['name'], chosen))
            self.select = None
        elif tag == 'textarea' and self.text is not None:
            if self.form is not None:
                self.form['fields'].append((self.text[0], self.text[1].lstrip('\n')))
            self.text = None


class Browser:
    def __init__(self, site):
        self.site = site.rstrip('/')
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def get(self, path):
        with self.opener.open(self.site + path, timeout=60) as answer:
            return answer.geturl(), answer.read().decode()

    def form(self, path, having):
        """The form of a page that has a field with this name."""
        address, page = self.get(path)
        forms = Forms()
        forms.feed(page)
        for form in forms.forms:
            if any(name == having for name, _ in form['fields']):
                return form, address
        sys.exit(f'{path} has no form with the field {having}. It answered from {address}.')

    def send(self, form, address, values, file=None):
        fields = [(name, values.pop(name, value)) for name, value in form['fields']] + list(values.items())
        target = urllib.parse.urljoin(address, form['action'] or address)
        if file is None:
            body, kind = urllib.parse.urlencode(fields).encode(), 'application/x-www-form-urlencoded'
        else:
            edge = uuid.uuid4().hex
            parts = [f'--{edge}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode() for name, value in fields]
            field, name, content = file
            parts.append(f'--{edge}\r\nContent-Disposition: form-data; name="{field}"; filename="{name}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode() + content + b'\r\n')
            body, kind = b''.join(parts) + f'--{edge}--\r\n'.encode(), f'multipart/form-data; boundary={edge}'
        try:
            with self.opener.open(urllib.request.Request(target, data=body, headers={'Content-Type': kind}), timeout=120) as answer:
                return answer.geturl(), answer.read().decode()
        except urllib.error.HTTPError as refused:
            sys.exit(f'{target} answered {refused.code}.')

    def sign_in(self, email, password):
        form, address = self.form('/login', '_username')
        arrived, _ = self.send(form, address, {'_username': email, '_password': password})
        if arrived.rstrip('/').endswith('/login'):
            sys.exit('Signing in did not work.')


def main():
    if len(sys.argv) < 5 or sys.argv[1] not in ('put', 'look'):
        sys.exit(__doc__)
    browser = Browser(sys.argv[2])
    browser.sign_in(sys.argv[3], sys.argv[4])
    if sys.argv[1] == 'look':
        _, page = browser.get('/venues')
        sys.exit(None if VENUE in page else 'The venue is not in the list.')

    form, address = browser.form('/venues/new', 'venue[name]')
    venue, _ = browser.send(form, address, {'venue[name]': VENUE})
    if '/venues/new' in venue:
        sys.exit('The venue was not saved.')
    path = urllib.parse.urlparse(venue).path + '/files/new'
    form, address = browser.form(path, 'attachment[_token]')
    with open(sys.argv[5], 'rb') as file:
        arrived, _ = browser.send(form, address, {'attachment[title]': 'Preizkus'}, ('attachment[files][]', 'preizkus.bin', file.read()))
    if arrived.endswith('/files/new'):
        sys.exit('The file was not saved.')


if __name__ == '__main__':
    main()
