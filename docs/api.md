# The API for apps

For whoever writes an app that uses CUG, first of all Unbound 512. [config/openapi.yaml](../config/openapi.yaml) describes every request and answer, and a running server sends the same document as `/api/openapi.json`. This page has what doesn't fit in there. [scripts/api-client.py](../scripts/api-client.py) does all of it in one short script.

An app only needs the address that a person types in. `GET /.well-known/cug` there says where everything else is, and which versions of the API the server speaks.

## Signing in

OAuth 2 authorization code with PKCE. The app never sees a password and doesn't need to know about single sign-on.

1. Make a random `code_verifier` and a random `state`. Open `authorization_endpoint` in the phone's browser, not in a web view, with:

   | | |
   |---|---|
   | `response_type` | `code` |
   | `client_id` | `unbound512` |
   | `redirect_uri` | `si.gzt.unbound512:/oauth/callback` |
   | `scope` | `library.read`, or `library.read library.publish` |
   | `state` | the random value |
   | `code_challenge` | SHA-256 of the verifier, base64url without `=` |
   | `code_challenge_method` | `S256` |

2. The user signs in and allows it. The browser opens the callback address with `code` and `state`. Ignore it if `state` is not the one from step 1. With `error=access_denied`, the user said no.
3. Within five minutes, post `grant_type=authorization_code`, `client_id`, `redirect_uri`, `code` and `code_verifier` to `token_endpoint`. `device_name` is optional, such as "Pixel 9": the user sees it in the list of connected devices.

The answer has an `access_token` for 15 minutes and a `refresh_token`. Send the first with every request as `Authorization: Bearer ...`. Keep the second in the phone's keystore.

**Renewing.** Post `grant_type=refresh_token`, `client_id` and `refresh_token`. The answer has two new tokens; store them before using them.

- Renew one at a time. If several requests get a 401 at once, one renews and the others wait.
- If no answer came, try again with the same refresh token. That works until the new one has been used.
- An old refresh token that turns up after that counts as stolen, and signs the device out.
- `400` with `invalid_grant` means that the device is signed out. Ask the user to sign in again, and keep the saved patches.

A device signs in again after 90 days, unless the operator set something else, and when the user's password changes. The user can disconnect it on the account page at any time. To sign out from the app, send `DELETE /api/v1/me/device`, then forget the tokens and every copy of contacts.

Everything needs HTTPS. Only `localhost`, `127.0.0.1` and `[::1]` work without, for development.

## When something is refused

Errors are `application/problem+json`. Decide by `type`, which is `urn:cug:problem:` and one of the names in the OpenAPI document. Show `detail` to the user; it follows `Accept-Language`, in Slovenian or English.

`no-crew`, with a 403, means that the user is in no crew at the moment, so nothing else works. Show the text, keep the saved patches, and stay signed in: it ends as soon as a crew takes them in.

Something the user may not see is a 404, the same as something that doesn't exist. Ignore fields you don't know: new ones may appear within version 1.

## Keeping a copy of the lists

`updated_since` returns what changed at or after a time, so go a minute further back than the last time you asked. It returns archived venues too. It can't return what was deleted, or what the user isn't allowed to see any more. To find those, read the whole list now and then, and drop what isn't in it.

A show can have performances that aren't at a venue, such as in a garden or on a square. Those have a `place` with a name and maybe an address, and `venue`, `space_id` and `patch` are null. Only the answer about a show has them: what is in the answer about a venue is at that venue.

Not every performance is of a show. What others do in the house, such as a concert, has a `show` with a title like any other, and `one_off` is true in it. It isn't in the list of shows.

The list only knows about the venue's own details. For a saved patch, ask `GET /api/v1/patches/{id}` and compare `newest_revision`.

## Publishing

Send the file exactly as it is on the phone. The server keeps the bytes and returns the same ones.

- **`base_revision`** is the number of the revision that the file was made from.
- **409** means that somebody published in between, and nothing was stored. `newest` has the number, author, time and note of theirs. Offer to publish as a new patch, or to look at the newer one first.
- **`Idempotency-Key`**: a random value, the same when you repeat a request because no answer came. You then get what the first request made, even if somebody has published since. Use a new one for every new publish. It works for 7 days, for new venues and patches too.
- **201** is new, **200** was there already: the same request as before, or the same bytes as the newest revision.
- A file whose `id` differs from the patch's is refused with the reason `different_patch`. Publish it as a new patch.
- `can_publish` says beforehand whether the user may.

What the app calls a venue is one saved patch. Its `id` is `external_id` here, and it isn't unique: the same file can be published at several venues. So keep the server's address and the patch's `id` with each saved patch, next to the revision number and `sha256` of what was downloaded.

## Another app

Each app needs its own client, which the operator creates on the server. It has no secret. The command is at the top of [scripts/api-client.py](../scripts/api-client.py).
