# Venuebook: implementer brief

> The brief this project started from, kept in its own words; only the layout was tidied. Venuebook was the working name; the project is now called CUG. What else has changed since is in [HANDOFF.md](../HANDOFF.md).

This is the starting prompt for a new project in its own repository. Everything needed is in here. "Venuebook" is a working name; nobody has checked whether it is taken.

You are building Venuebook, a self-hosted web app where a small theatre/lighting crew keeps what it knows about venues and the shows it did there. Read this whole brief, then build milestone 1 and stop for review. Do the milestones in order.

## 1. Purpose

Open a venue (mostly theatres) and see its details, contacts, equipment, patches, plans, 3D files, photos, remarks, and every show done there.

Open a show and see its show files, photos, notes, and every venue it played.

Unbound 512, a phone app for DMX lighting, opens patches from it and publishes patches to it.

Later: seating layouts that a ticketing system can use.

It is private for now: a few trusted users, nothing visible without signing in. Later a public version is possible, so don't block it, but don't build for it.

## 2. Decisions already made

| Topic | Decision |
|---|---|
| Framework | Symfony (current stable; prefer the LTS if it is recent), Doctrine ORM, the PHP version it recommends |
| Pages | Twig with Symfony UX (Turbo, Stimulus), AssetMapper. No separate JavaScript frontend |
| Data entry | EasyAdmin for administration; own Twig pages for everyday use |
| API | API Platform or plain controllers, your choice at milestone 3; must produce an OpenAPI document |
| Database | PostgreSQL |
| Deployment | Docker Compose, behind the operator's own HTTPS reverse proxy |
| Sign-in | Local accounts always; OIDC optional. The owner runs Authentik |
| Licence | AGPL-3.0-or-later |
| Dependencies | Free and open source only, compatible with the AGPL. Check each one |

The owner knows Symfony and .NET (MVVM, ORM). Follow ordinary Symfony conventions so they can review and change the code. Prefer the framework's own way over clever abstractions.

## 3. Data model

Use UUIDs as public ids. Give every main record created/updated times and who did it.

Venue: name, address, city, country, coordinates (optional), website, access and load-in, general remarks, last checked (date and user), owner, visibility (only private for now).

Space: belongs to a venue. Name (main hall, studio), stage width/depth/height, power, DMX points, rigging, capacity, remarks. A new venue gets one space automatically; the interface hides the idea of spaces while there is only one.

Contact: name, organisation, phone, email, remarks. Linked to any number of venues and shows, each link with a role ("house technician").

EquipmentItem: belongs to a venue, optionally a space. Category, manufacturer, model, quantity, location, condition, remarks, last checked.

Patch: belongs to a space. Name ("House rig"). Has PatchRevisions.

PatchRevision: number (1, 2, ...), the original file bytes, SHA-256, size, note, author, time, and a small extracted summary (section 5). Never changed after it is created.

Show: title, company, status (planned, active, archived), description, remarks.

Performance: one show in one space, on a date or a range of dates. Notes, what went wrong, optionally the PatchRevision that was used. This is the cross-reference in both directions.

Attachment and AttachmentRevision: kind (plan, 3D, photo, show file, document, other), title, original filename, MIME type, size, SHA-256. Belongs to exactly one venue, space, show or performance; enforce that in the database. A new upload makes a new revision.

User: name, email, role, local password hash (optional), OIDC issuer and subject (optional).

Deleting: archive venues and shows by default. Permanent deletion is for admins, with a clear confirmation. A contact must be fully deletable, since it is personal data.

## 4. Sign-in and roles

Roles: viewer (read), editor (create, change, publish), admin (users, permanent deletion). Enforce them with voters on the server, not only by hiding buttons.

Local accounts: Symfony's password hasher, login throttling, no open registration. The first admin is created by a console command that asks for the password.

OIDC: authorization code flow with PKCE, state and nonce, configured by environment variables (OIDC_ENABLED, issuer, client id, client secret, scopes, group claim, group-to-role mapping). Use the discovery document and a maintained library. Validate signature, issuer, audience, expiry and nonce.

Identify an OIDC user by issuer and subject. Don't join it to a local account just because the email matches; let a signed-in user link it themselves.

A user in none of the mapped groups gets no access. Take the role from the groups at each login.

LOCAL_LOGIN_ENABLED=false may hide local login. A console command must still get an admin in if the identity provider is down.

Document the Authentik setup step by step in the README.

## 5. The Unbound 512 venue file

The app saves a patch as JSON in UTF-8, <name>.u512venue. Version 1:

```json
{
  "format": "unbound512-venue",
  "version": 1,
  "id": "0123456789abcdef",
  "name": "House rig",
  "notes": "optional",
  "saved": "2026-12-27T18:00:00.000Z",
  "patch": {
    "universe": 1,
    "types": [{"name": "...", "console": "...", "lib": {}, "channels": []}],
    "heads": [{"id": 1, "name": "Spot 1", "address": 1, "universe": 1, "number": 5, "type": 0}],
    "groups": [{"id": 1, "name": "Front", "members": ["..."]}],
    "panTilt": {}
  }
}
```

The example shows the shape, not every field. The app's app/lib/venues/venue.dart is the reference. At the time of writing this format was new and not yet committed or released: ask the owner for the current version and a few sample files before milestone 3.

Known facts:

id is 16 lowercase hex digits, the same in every copy. What the app calls a venue is one saved patch, so its id identifies a Venuebook Patch, not a Venuebook Venue. Store it on the Patch as external_id; don't assume it is unique, since a file can be copied to another space.

A head's type is an index into types. Address is 1-512; universe is 1-63999.

Limits in the app: file 8 MiB, 4096 heads, name 60 characters, notes 4000.

A type may have count in place of its channels. That is deliberate: the channel data came from a GDTF file the user has no right to pass on. The receiving app fills it in from its own copy.

Rules for the server:

Store and return the exact bytes. Never re-encode the file, and keep fields you don't know.

Validate the envelope and limits, and treat every value as untrusted. Refuse invalid files with a clear message. For a newer version, store the file but show "no preview".

Extract for display only: head count, universes, and a table of number, name, type, universe, address and channel count. A heads table on the web page is the main use of it.

Files with full channel lists for user-imported fixtures shouldn't arrive, because the app uses its "to share" form when publishing. Don't fetch or fill in GDTF data on the server.

## 6. Files

Files live on a volume outside the web root, under generated names. The original name is only metadata. Downloads go through a controller that checks access.

Accept any type, including WYSIWYG, MagicQ, MVR and CAD files, up to a configurable size. Never unpack or run them. Serve them as downloads with nosniff.

Show only verified raster images and PDFs inline. Treat SVG and HTML as downloads.

Make thumbnails for photos, and remove location metadata from the thumbnails. Say in the interface that the original keeps its metadata.

Large uploads must work: document the body size and timeout settings for PHP and the proxy.

## 7. Direct integration with Unbound 512

The app is written in Flutter for Android and iOS, in another repository, under the MIT licence. It talks to Venuebook only over the HTTP API. Don't copy AGPL code into it.

You build the server side and the documented contract. The app side is a separate task in the app's repository, described here so that the contract fits it.

What the user does

In the app's settings, enters the Venuebook address and taps Sign in. The phone's browser opens; they sign in locally or through Authentik and return to the app.

Opens Library, searches venues, and sees details, contacts, patches and past shows.

Taps a patch to save it on the phone. From then on it works with no network.

After changing the rig on site, taps Publish, picks or creates a venue, and adds a note.

Later sees "newer revision available" on a saved patch, and chooses whether to take it.

App sign-in

Venuebook issues its own tokens, so the app works the same with or without OIDC. The app never talks to Authentik directly.

OAuth 2 authorization code flow with PKCE (S256), as a public client with no secret. Suggested: league/oauth2-server-bundle; check its maintenance and Symfony support first.

Redirect address: si.gzt.unbound512:/oauth/callback, matched exactly. (The app's id is si.gzt.unbound512.) Show a consent page naming the app.

Access tokens of about 15 minutes; rotating refresh tokens, stored hashed if the library allows.

Scopes: library.read and library.publish. The user's role still applies on each request.

A "Connected devices" page where a user can revoke a phone.

HTTPS is required, except for localhost in development.

API, version 1

All under /api/v1, JSON, with errors as application/problem+json.

| Request | Purpose |
|---|---|
| GET /.well-known/venuebook | No sign-in. Server name, API versions, sign-in addresses, upload limit |
| GET /api/v1/me | User, role, scopes |
| GET /api/v1/venues?q=&updated_since=&cursor= | Search and page through venues |
| POST /api/v1/venues | Create a minimal venue (name, city) with its first space |
| GET /api/v1/venues/{id} | Details, spaces, contacts, patches, performances, attachment list |
| GET /api/v1/patches/{id} | Patch and its revisions, newest first |
| GET /api/v1/patches/{id}/revisions/{n}/file | The exact venue file, with ETag |
| POST /api/v1/spaces/{id}/patches | Create a patch with revision 1 |
| POST /api/v1/patches/{id}/revisions | Publish a new revision |
| GET /api/v1/shows, GET /api/v1/shows/{id} | Shows and where they played |
| GET /api/v1/attachments/{id}/file | Download the newest revision |

Publishing rules:

The request is multipart: the file, a note, and base_revision for a new revision.

If base_revision isn't the newest, answer 409 with the newest revision's number, author, time and note. The app then offers to publish as a separate patch, or to look at the newer one first. Never merge and never overwrite. Check it inside a transaction with a lock.

Accept an Idempotency-Key, so that a retry on bad venue Wi-Fi doesn't publish twice.

If the bytes equal the newest revision, return that one instead of making another.

What the app will keep (for the later app task)

Beside each saved patch, not inside the venue file: server address, venue id, patch id, revision number and the hash of what it downloaded. This tells it whether the patch was changed locally, on the server, or both.

The refresh token in the phone's keystore. Signing out removes it and leaves saved patches alone.

Taking a newer revision never silently replaces local changes.

No library request may delay or interrupt DMX output. On a phone joined to a lighting network with no internet, the library just says it can't be reached. The app binds itself to that network, so the app task must check how library requests and the DMX link coexist.

The app's existing files venue.dart, venue_store.dart and venues_screen.dart are where this joins on. A saved venue there corresponds to one Patch here.

## 8. Deployment

compose.yaml with the app and PostgreSQL. FrankenPHP or PHP-FPM with a web server: pick one and say why. Add a worker only when something needs it.

Named volumes for the database and files; health checks; a non-root app user; pinned versions.

Settings through environment variables, with a commented .env.example. No default passwords and no secrets in the repository or image.

Trusted proxy settings documented. Migrations run by a documented, explicit command.

Backup and restore scripts covering database and files together, with the restore tested.

## 9. Security and privacy

CSRF protection on forms, escaping everywhere, a content security policy, secure cookies.

If remarks allow Markdown, sanitise the output.

Don't log tokens, passwords, contact details or file contents.

Contacts are personal data: signed-in users only, exportable and deletable.

Keep a simple activity log: who created, changed, published or deleted what.

## 10. Look and language

Works well on a phone held in a dark theatre, and on a desktop. Dark theme by default, with a light one. Plain and fast; large touch targets.

English first, all text through Symfony's translator so that Slovenian can be added.

A search box on every page covering venues, shows, contacts and equipment.

Footer: version, and a "Source code" link to the source of the running version, set by an environment variable. This helps operators of modified copies to meet the AGPL.

## 11. Milestones

Venues. Compose setup, local and OIDC sign-in, roles, venues, spaces, contacts, equipment, attachments with revisions, search, backup and restore.

Shows. Shows, performances, and the cross-references both ways.

Patches and API. Patch upload and heads table on the web, app sign-in, the API of section 7, its OpenAPI document, and a small script that signs in, downloads and publishes.

App integration. In the Unbound 512 repository, as its own task: read only first, then publish.

Comfort. Photo galleries, a printable venue sheet, equipment CSV import and export.

Seating. Layouts per space: sections, rows, seats, accessible places, restricted views. Export only, no ticket sales. Look at pretix first and check its import format and licence.

Milestone 1 is done when, on a clean machine:

docker compose up and the documented commands give a working site with a first admin

signing in works locally, and through a test OIDC provider, with groups giving the right role

a viewer can't change anything, including by sending requests directly

a venue can be filled in with a contact, equipment, a PDF plan and photos, and found by search

uploading a file again keeps the older revision downloadable

a backup restores into an empty installation with its files intact

the tests, static analysis and coding style checks pass in CI

## 12. How to work

Tests: unit tests for rules, functional tests for pages, permissions and the API. For patches, test the byte-for-byte round trip, the 409 case, two simultaneous publishes and a repeated idempotency key. Use invented data, never real contacts or show files.

Tools: PHPUnit, PHPStan at a high level, PHP-CS-Fixer, composer audit.

Repository: LICENSE with the full AGPL text, SPDX lines in source files, README.md (install, Authentik, proxy, backup), docs/decisions.md, and HANDOFF.md with the current state.

Check current documentation for library versions and support instead of relying on memory.

Work in small commits. Don't publish, push or deploy anything without the owner's go-ahead.

Not wanted: microservices, Kubernetes, live collaboration, reading proprietary show files, public pages, or ticket sales.

## 13. Ask the owner before you start

The final name, and where the repository should live.

The names of the Authentik groups for the three roles.

The largest file they expect to store.

You can start with sensible defaults while waiting: venuebook; venuebook-viewers, venuebook-editors and venuebook-admins; and 500 MB.
