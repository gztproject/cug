# Handoff

State on 27 December 2026: **milestones 1 and 2 are built and wait for review.** The code is public at [github.com/gztproject/cug](https://github.com/gztproject/cug). There is no release yet.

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
3. **Patches and API.** As in the brief.
4. **App integration.** In the Unbound 512 repository, as its own task.
5. **Comfort.** Photo galleries, a printable venue sheet, equipment import and export.
6. **Seating.** Layouts for export, no ticket sales.
7. **Mobile.** Installable on a phone, nearest venue by location, "Is this still current?" when it opens. It can come right after the shows if it is wanted sooner. Venues already have coordinates and the feedback exists.

## Notes for the next steps

**Patches:**

- Ask the owner for the current version of the venue file and a few samples first.
- A patch belongs to a space. `Performance` gets an optional link to the version of the patch that was used, and its form a choice of those at that space.
- `PermanentDeleter` has to remove the patches' files, and `backup.sh` has to check them. Both only know `attachment_revision` now.
- `ScopeGuard` lists what other crews keep at a venue, and patches belong in that list. `PermissionTest` fails for every new address that changes something until it is covered there.

## Not verified

- The publish workflow has never run on GitHub, because there has been no version tag yet. Releases were rehearsed with a local registry.
- The Slovenian texts were not written by a stage technician. Terms such as *prizorišče* and *obešanje* need the owner's eye.
- Single sign-on was tested with Authentik 2026.11 over HTTP on one machine, not behind HTTPS.
- Nobody has checked trademarks or Google Play for the name. An unrelated app called CUG is in Apple's App Store, and cug.si, cug.app, cug.io, cug.eu and cug.com are registered.
- Only nginx was tested in front of the app. The Caddy and Traefik notes come from their documentation and general knowledge.

## Open questions for the owner

1. The Authentik groups and the crews they belong to. Until then: `cug-viewers`, `cug-editors`, `cug-admins`.
2. The largest file to expect. Until then: 500 MB.
