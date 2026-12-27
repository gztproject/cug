# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Venues with spaces, contacts, equipment and files; every upload of a file keeps the earlier versions.
- Shows with their contacts and files, and performances that link them to venues. A show lists where it played, a venue lists what played there.
- Crews. Venues, shows, contacts and files are visible to everyone signed in, to a crew, or only to their owner.
- "Is this still current?" on every venue. The crew that keeps the venue decides about reported changes.
- Local accounts and single sign-on through OpenID Connect, with rights from groups.
- Search across venues, shows, contacts and equipment, activity log, administration, dark and light theme. Slovenian first, with English as the second language.
- Backup and restore of the database and files together.
- Images for version tags, with the channels `latest`, `rc`, `beta` and `dev`.

### Fixed

- A venue that only its owner sees could not be edited once it had a contact or file that a crew keeps.
