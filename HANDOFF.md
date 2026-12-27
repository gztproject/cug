# Handoff

State on 27 December 2026: **milestone 1 is built and waits for review.** Nothing was pushed or published.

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
2. **Shows.** Shows, performances, and the cross-references both ways.
3. **Patches and API.** As in the brief.
4. **App integration.** In the Unbound 512 repository, as its own task.
5. **Comfort.** Photo galleries, a printable venue sheet, equipment import and export.
6. **Seating.** Layouts for export, no ticket sales.
7. **Mobile.** Installable on a phone, nearest venue by location, "Is this still current?" when it opens. It can come right after the shows if it is wanted sooner. Venues already have coordinates and the feedback exists.

## Notes for the next steps

**Shows** touch these places:

- `chk_attachment_one_target` in the database, and `Attachment`, have to accept a show and a performance.
- Contacts need a link to shows, like `VenueContact`.
- `VenueScopeGuard` has to count other crews' performances before a venue becomes private.
- Search has to include shows, and `PermissionTest` needs the new records in its list.
- A show uses the same scope as a venue. On a shared venue, other crews see only the performances of shows that are shared.

**Patches:** ask the owner for the current version of the venue file and a few samples first.

## Not verified

- The GitHub workflows have never run on GitHub. Their steps ran here from a fresh clone, and releases were rehearsed with a local registry.
- The Slovenian texts were not written by a stage technician. Terms such as *prizorišče* and *obešanje* need the owner's eye.
- Single sign-on was tested with Authentik 2026.11 over HTTP on one machine, not behind HTTPS.
- Nobody has checked trademarks or Google Play for the name. An unrelated app called CUG is in Apple's App Store, and cug.si, cug.app, cug.io, cug.eu and cug.com are registered.
- Only nginx was tested in front of the app. The Caddy and Traefik notes come from their documentation and general knowledge.

## Open questions for the owner

1. Where the repository should live. The image name follows from its owner.
2. The Authentik groups and the crews they belong to. Until then: `cug-viewers`, `cug-editors`, `cug-admins`.
3. The largest file to expect. Until then: 500 MB.
