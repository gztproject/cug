# Decisions

What was decided while building CUG, and why. The [brief](brief.md) has the decisions that were made before.

## Name and look

The project is called **CUG**, with `cug` as the technical name: the word Slovenian stage crews use for a fly bar. The brief used the working name Venuebook, and spelled out two things that change with it:

- The groups are `cug-admins`, `cug-editors` and `cug-viewers`.
- The address that the phone app looks for (milestone 3) will be `/.well-known/cug`, not `/.well-known/venuebook`. The app's side of the contract has to say the same.

The letters hang from a fly bar, the U lower and lit. Colours have one job each: amber for the main action, blue for links and information, red only for faults and mistakes. So a button that deletes for good isn't red; the page around it explains and asks. Amber is too pale for letters and lines on the light theme, so those are `#8a5a00`. Links and mistakes are darker there too. All text has a contrast of at least 4.5 to 1.

## Who may do what

A record is a venue, a show, a contact or a file. Each has an owner, who made it, and belongs either to a crew or to its owner alone. Whoever it belongs to is its *keeper*. Separately, it is either shared with everyone who is signed in, or not. That gives the three choices in the forms: everyone, one crew, or only me.

| The record | Sees it | Changes it | Deletes it for good |
|---|---|---|---|
| A crew's, shared | everyone signed in | that crew's editors | administrators |
| A crew's, not shared | that crew's members | that crew's editors | administrators in that crew |
| One person's, shared | everyone signed in | that person, while an editor in some crew | administrators |
| One person's, not shared | that person | that person | that person |

- **Contacts are the exception:** whoever may change a contact may also delete it. They are personal data, and a crew without an administrator would otherwise have no way to remove somebody.
- Spaces and equipment are part of their venue and follow its rules. A file or contact at a venue or show has its own keeper, so your crew can add its own private plans to a venue that another crew keeps. A file is never visible to somebody who can't see what it belongs to.
- **Administrators don't see other crews' private records.** They can add themselves to a crew, and the activity log shows it.
- Viewers can do two things besides reading: keep records that only they see, and answer "Is this still current?". They can't change anything that somebody else sees.
- A venue or show can't be made private while others keep something there: contacts, files, or shows that played at the venue. They would lose sight of their own records.

The rule is in one class, `App\Security\ScopePolicy`, once for objects and once for queries. `RecordVoter` applies it. `ScopePolicyTest` checks this table and `PermissionTest` sends the requests directly.

## Shows and performances

A performance is one show in one space, on a day or a run of days. It is the link between the two: the show lists where it played, the venue lists what played there, and both lists lead to the same page.

- **A performance belongs to its show.** Whoever may change the show may change it. To see it, you have to see the show *and* the venue. On a shared venue, other crews don't learn that a private show played there; on a shared show, they don't learn about a private venue.
- That includes *what went wrong*. If other crews should know something about the venue itself, it belongs in the venue's remarks, or in the answer to "Is this still current?".
- **A show can only play where everybody who keeps it sees the venue.** Otherwise part of a crew would miss some of its own performances. For the same reason, a show can't move to a crew that can't see every venue where it played.
- A new show starts with the crew, not shared. A new venue starts shared.
- The brief's three states are *planned*, *playing* and *archived*. The last one is the same archive that every record has, so it also has a date and can be undone. An archived show stays in the venue's list and in the search, marked, because old shows are what people look up.
- Which lighting patch was used is added to a performance together with the patches.

## Feedback instead of approval

Anyone who sees a venue can say "Yes, still current" or describe what is different. The first updates the venue's *last checked* date. The second stays on the page for its keeper, who marks it done or dismisses it. Feedback never changes the details by itself, and nothing waits for approval. The mobile app will ask the same question.

## Framework and packages

- **Symfony 7.4 LTS, not 8.** Bug fixes until November 2028 and security fixes until November 2029, while 8.2 ends in July 2027. A small self-hosted app shouldn't need a new major version twice a year.
- **`drenso/symfony-oidc-bundle` for OpenID Connect.** Symfony 7.4 can check tokens but doesn't have the sign-in itself; 8.2 does, which is worth a look at the next LTS. Two checks were added in front of the bundle's own: the ID token must have an expiry and a subject and be meant for this client (`CompleteIdToken`), and the discovery document must belong to the configured issuer (`DiscoveryGuard`).
- **FrankenPHP, in its ordinary one-request-at-a-time mode.** One container with the web server and PHP together, so there is no second service and no shared volume for assets, and an upload goes straight to PHP. Worker mode would be faster, but then state can leak from one request to the next.
- **PostgreSQL 18** with its own `unaccent`, so a search for "skofja" finds "Škofja". No separate search service.
- `scripts/check-licences.php` stops the checks when a dependency has a licence that isn't on its list.

## Signing in

- Somebody who signs in through the provider is known by issuer and subject. An email address never joins two accounts. It is unique only among accounts with a local password.
- Rights from groups are set at every sign-in. A crew membership that an administrator gave by hand stays, unless the groups name the same crew.
- `OIDC_ROLE_MAP` names crews, because a right belongs to a crew. The brief's three groups fit one crew; more crews need more groups.
- Sessions end 12 hours after sign-in (`SESSION_LIFETIME`), also while in use. This limits how long somebody keeps a right after leaving a group. A new password ends that user's other sessions.
- The way in when the provider is down is a one-time link from the console, not a permanent emergency account.

## Files

- Stored files are never changed or overwritten; a new upload is a new version. Two people uploading at once get two versions.
- The browser shows only images and PDFs whose content was verified, not just their name. Everything else, SVG and HTML included, is a download.
- Thumbnails are new WebP images without any metadata. The original keeps its metadata, and the page says so.
- An empty file is refused, because it is nearly always a failed export.

## Database

Rules that must never break are also in the database: a file has exactly one place, visibility and crew fit together, coordinates come in pairs, version numbers don't repeat, a performance doesn't end before it starts.

Deleting a venue for good takes its performances and their files with it, also those of other crews; the shows stay. The page that asks for confirmation says how many there are, but not whose. Deleting a show does the same the other way round.

Venues, spaces, equipment, shows, performances and files are archived. Users are switched off and crews stay. The last space of a venue can't be removed.

## Logs and activity

The app logs warnings and errors only, and there is no access log, because addresses contain search terms and those can be names. The activity log has who, when, what kind of record and which fields, but never the values. It names a record only if everyone can see it, and never names a contact.

## Backup

The database is saved first and the files second. Files never change, so one that arrives in between is only extra. One that is deleted in between is noticed and the backup fails.

## Releases

A version tag builds the image and moves `latest`, `rc`, `beta` or `dev`. Two rules go with it:

- The checks run before the image is published.
- Updating the tables is a separate command, as the brief asks. It doesn't happen when the container starts.

## Languages

**Slovenian first.** The site starts in Slovenian, also in a browser that is set to English, because many people here have theirs that way. Everybody can switch at the bottom of any page, and the choice is remembered. `DEFAULT_LOCALE` changes the start for a whole installation. Names that the app gives by itself, such as that of the first space, are Slovenian, and so are the texts in the tests.

Both languages are complete, including administration. What only an operator or a developer reads is in English: console commands, logs, code and documentation. Texts are whole sentences with ICU plurals, because Slovenian has a dual and changes word endings. Slovenian is the original: a test fails when another language misses a text or a placeholder.
