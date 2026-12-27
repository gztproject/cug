# Handoff

State on 27 December 2026: **milestones 1 to 3 are built and wait for review.** The code is public at [github.com/gztproject/cug](https://github.com/gztproject/cug). The first test release, `v0.1.0-beta.1`, has milestones 1 and 2.

The [brief](docs/brief.md) is where this started, [docs/decisions.md](docs/decisions.md) says why things are the way they are.

## What changed from the brief

The owner added these after writing it:

- **The name is CUG,** with its own logo, colours and typeface. [Decisions](docs/decisions.md#name-and-look) has the addresses and groups that change with it.
- **Crews.** People belong to one or more crews. A crew keeps its shows to itself unless it shares them; venues are usually shared.
- **Three scopes** for venues and shows: everyone signed in, a crew, only me. This replaces "only private for now". Nothing is public.
- **Feedback:** anyone who sees a venue can confirm that it is still current or say what changed.
- **Slovenian first, English second,** more languages later.
- **A mobile app (PWA)** that finds the nearest venue and asks whether it is still current.
- **Releases by tag:** a version tag builds the image and moves release channels.

## Milestones

1. **Venues.** Done, waits for review.
2. **Shows.** Shows, performances, and the cross-references both ways. Done, waits for review.
3. **Patches and API.** Patches with versions and a table of heads, sign-in for the app, the [API](docs/api.md) and a sample script. Done, waits for review.
4. **App integration.** In the Unbound 512 repository, as its own task.
5. **Comfort.** Photo galleries, a printable venue sheet, equipment import and export.
6. **Seating.** Layouts for export, no ticket sales.
7. **Mobile.** Installable on a phone, nearest venue by location, "Is this still current?" when it opens. It can come right after the shows if it is wanted sooner. Venues already have coordinates and the feedback exists.

## Notes for the next steps

**App integration:**

- [docs/api.md](docs/api.md) is the contract, with the steps for signing in, renewing and publishing. Section 7 of the brief says what the app keeps and how it behaves without a network.
- The brief says `/.well-known/venuebook`; it is `/.well-known/cug`.
- The app is MIT and this is AGPL, so none of this code may go there. That includes `scripts/api-client.py`.
- `VenueFileReader` was written from the app's source, version 1 of the format. If the format changes, change it here too. A newer version is stored but not shown.

**For everything new:**

- `PermissionTest` fails for every new address that changes something until it is covered there, and `SiteTest` has the list of pages.
- A new kind of record that a crew keeps at a venue or show belongs in `ScopeGuard`, and its files in `PermanentDeleter` and `backup.sh`.

## Not verified

- The Unbound 512 app doesn't talk to the API yet. The sample script and the tests did, and a real browser showed the sign-in page.
- The venue files in the tests are invented after the app's source. No file that the app itself saved was at hand.
- The publish workflow has run on GitHub for one beta tag. The other channels were only rehearsed with a local registry.
- The Slovenian texts were not written by a stage technician. Terms such as *prizorišče*, *obešanje*, *patch* and *naprave* (heads) need the owner's eye.
- Single sign-on was tested with Authentik 2026.11 over HTTP on one machine, not behind HTTPS.
- Nobody has checked trademarks or Google Play for the name. An unrelated app called CUG is in Apple's App Store, and cug.si, cug.app, cug.io, cug.eu and cug.com are registered.
- Only nginx was tested in front of the app. The Caddy and Traefik notes come from their documentation and general knowledge.

## Open questions for the owner

1. The Authentik groups and the crews they belong to. Until then: `cug-viewers`, `cug-editors`, `cug-admins`.
2. The largest file to expect. Until then: 500 MB.
