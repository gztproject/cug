# Handoff

State on 1 January 2027: **milestones 1 to 3, 5 to 7, 10 to 12 and 14, the round after them, crews and maps, the calendar, venue import and export, and the equipment tree are built and wait for review.** The code is public at [github.com/gztproject/cug](https://github.com/gztproject/cug). The first release is `v1.0.0`, the same code as the last beta, `v0.1.0-beta.13`; the owner chose that number. It has all of this, the first part of the redesign, and what a review of the whole app led to: answers to being put on a performance, a choice of what one is told and how, staying signed in through the provider, a status page, and a backup that is tried for real. It also has the bars of a space and the lighting plot of a patch; putting places into a patch is behind `PLOT_EDIT_ENABLED`, which is off by default, because only Unbound 512 from its `v0.1.0-beta.3` on opens such a patch. The page about Unbound 512 says how to get the app on an iPhone through TestFlight. The second release is `v1.1.0`, the same code as its last beta, `v1.1.0-beta.3`: a bar of a space can be turned, so that a truss can run along a side wall, the page for the bars draws what is typed, and its empty rows no longer keep it from being saved. Opening the address `/logout` as a page leads to the button that signs out and not to an error. Signing in through the identity provider with the tick for staying signed in works in Chrome and its relatives, where the button did nothing; a server on 1.0.0 should not get `offline_access` in `OIDC_SCOPES` before it is updated. The third release is `v1.2.0`, the same code as its last beta, `v1.2.0-beta.2`: [Claude](README.md#claude) can read and hand in venues where a site turns it on, performances can be somewhere that isn't a venue, one-off events that aren't a show can be on the calendar, and the equipment on a venue's page starts folded away.

The [brief](docs/brief.md) is where this started, [docs/decisions.md](docs/decisions.md) says why things are the way they are.

## What changed from the brief

The owner added these after writing it:

- **Fixture types from GDTF files and GDTF Share.** The brief said not to fetch GDTF data on the server. Now it fetches the list of fixtures, but [no files](docs/decisions.md#patches).
- **The name is CUG,** with its own logo, colours and typeface. [Decisions](docs/decisions.md#name-and-look) has the addresses and groups that change with it.
- **Crews.** People belong to one or more crews. A crew keeps its shows to itself unless it shares them; venues are usually shared.
- **Three scopes** for venues and shows: everyone signed in, a crew, only me. This replaces "only private for now". Nothing is public.
- **Feedback:** anyone who sees a venue can confirm that it is still current or say what changed.
- **Slovenian first, English second,** more languages later.
- **A mobile app (PWA)** that finds the nearest venue and asks whether it is still current.
- **Crews run themselves.** Whoever leads a crew invites people by mail and sets their rights. Site administrators add people the same way, to any crew; sign-in through Authentik needs no invitation. Nobody is without a crew. A crew can own a venue, once a site administrator confirms it. Contacts can be linked with users.
- **Administrators are ordinary users** until they switch on the administrator view.
- **Maps:** picking a place, looking up an address, what is near.
- **Ideas:** a link on every page that mails the owner, because the test version will be shown around.
- **Modules** that each crew turns on for itself: the calendar, and perhaps a board.
- **This is a sketch.** Once the first version has all its functions, there will be a general redesign and review of the interface. A first part of it is built, see milestone 13.
- **Equipment is sorted into a [tree](docs/decisions.md#sorting-equipment):** sound, light, video and other, with kinds in each and free text beside them. Which kinds there are is a first proposal.
- **Releases by tag:** a version tag builds the image and moves release channels. From 1.0.0 on, a change goes out as a beta first, is tried on a testing version, and is released after that, see [docs/releasing.md](docs/releasing.md#try-a-version-on-a-testing-version-first). The newest release is `v1.2.0`. The next beta is `v1.2.1-beta.1` for a fix, or `v1.3.0-beta.1` for something new.
- **Dates as 27. 12. 2026 and times as 14:30** everywhere, whatever the language.
- **The Unbound 512 app can be downloaded here,** with a warning that it is a beta, until it is in a store. [How to add a version](README.md#the-unbound-512-app).
- **Badges with initials or a picture** stand for people, and *Račun* is now *Moj profil*.
- **The address of a venue** has a postal code of its own.
- **Directions** open the phone's own navigation app.
- **HEIC photos,** as iPhones save them, are shown like any other.
- **Shared calendars, notifications, sending by email, a banner for the testing version** and an offer to install the app, see milestone 14.
- **The app updates its database when it starts,** instead of by a separate command, see [how it behaves](docs/decisions.md#releases).

## Milestones

1. **Venues.** Done, waits for review.
2. **Shows.** Shows, performances, and the cross-references both ways. Done, waits for review.
3. **Patches and API.** Patches with versions and a table of heads, sign-in for the app, the [API](docs/api.md) and a sample script. Done, waits for review.
   After it, on the owner's wish: **crews and maps**, as listed above. Done, waits for review. Then **venue import and export**, see [the format](docs/exchange.md). Done, waits for review.
4. **App integration.** In the Unbound 512 repository, as its own task.
   - Later, on the owner's wish: the release script of the app adds each version to CUG by itself. That needs an address for uploading and a key for it, because the API only knows people who sign in.
5. **Comfort.** Photo galleries, a [printable venue sheet](README.md#printing-a-venue), equipment import and export as [CSV](README.md#equipment-in-a-spreadsheet). Done, waits for review. Built before milestone 4, which belongs in the other repository.
6. **Seating.** [Seating plans](docs/seating.md) for each space, with export for pretix and as CSV. No ticket sales. Done, waits for review.
7. **Mobile.** [On a phone's home screen](README.md#phones), nearest venue by location, "Is this still current?" with a pause of 6 months after somebody confirms. Done, waits for review.
   - On the owner's wish since: pages that were opened stay readable without a network, contacts included, new photos wait on the phone, and people can stay signed in for 30 days after their last visit. Done, waits for review.
8. **Calendar,** a module that each crew turns on for itself, off by default: times and people for performances, a month view, and private links for other calendars. Done, waits for review. [How to use it](README.md#calendar), [why it is this way](docs/decisions.md#modules-the-calendar-and-perhaps-a-board).
   - Many dates on one page, venues found by typing, and assigning people with a right click in the calendar. "Loading time" was taken to mean the crew call, there is no separate time for the load-in.
   - People answer whether they can come, a lead can answer for them, and people without an account can be put on dates. Done, waits for review. [Why it is this way](docs/decisions.md#modules-the-calendar-and-perhaps-a-board).
   - To decide: whether it should also hold what isn't a performance, such as a rehearsal.
9. **Board,** the same kind of module: topics for a crew, perhaps tied to a show or venue. A live chat is not planned, the brief rules out live collaboration and crews have one already. The owner hasn't decided about it yet.
10. **Linux Show Player files.** The cue list, checks and a comparison of two versions are done and wait for review. [Why it is this way](docs/decisions.md#show-files).
    - Next, once the owner has looked at it: small changes to name, notes, colour, waits, fades, next action, order, perhaps volume. Only those values change, unknown fields stay, and the result is a new version. The patch editor shows how.
    - **Recordings, proposed and not decided:** upload them next to the show, only if somebody wants to. CUG matches them by path and name, says which are missing, and each can be listened to. Only the crew sees them, because of music rights and size, and phones don't keep them unless somebody asks for it. The folder can be downloaded as one ZIP, ready to open.
    - Not planned: playing a show, adding audio cues, routing, effects.
11. **3D rigs from MVR files.** Views from above and from the front, a view to turn, the table of fixtures and the comparison with a patch are done and wait for review. [Why it is this way](docs/decisions.md#rigs).
    - Later small changes: number, name, address, position, hanging position, and a copy of a fixture that is already in the file. Only those values change, everything else stays, and the result is a new version.
    - Not planned: full CAD, realistic beams. WYSIWYG and CAD files stay downloads unless they are exported as MVR.
    - An idea, not decided: a simple stage drawn from the venue's dimensions, with its bars. CUG has no positions of bars yet.
12. **Patch editor.** Heads of a patch can be changed on the web, also without a connection, and published as a new revision. Done, waits for review. [What can be changed, and why not more](docs/decisions.md#patches).
    - New types come out of a GDTF file or from [GDTF Share](README.md#fixture-library), by name, mode and number of channels.
    - Left out until somebody misses it: moving several heads by the same amount, sorting, and showing what each channel of a fixture does.
13. **Redesign and review of the whole interface.** Begun, waits for review: the first page, navigation, venue and show pages, lists, the calendar on a phone, the venue form, and the pages of a file, patch, seating plan and crew. Not touched yet: administration, sign-in, and the other forms. [Why it is this way](docs/decisions.md#name-and-look). Logo, colours and typeface are the ones the owner chose earlier.
14. **Calendars of others, notifications and sending.** Done, waits for review.
    - [Shared calendars](README.md#shared-calendars) with a list to review, [notifications](README.md#notifications), [sending a show or venue by email](README.md#sending-a-show-or-venue-by-email), [a testing version](README.md#a-testing-version), and the offer to install the app on a phone.
    - Since then: changes, removals, reminders and missing answers are told too, and everybody chooses for each kind of news whether it comes as a notification or by mail. Done, waits for review. [Why it is this way](docs/decisions.md#notifications).
    - Left out until somebody misses it: Nextcloud calendars that need a sign-in.
    - Kinds of news that were thought of and not built: a reported change to a venue the crew keeps, a new file or version on a show one works on, a summary of the week, and a new member of the crew.
15. **Claude.** The first part is done and waits for review: [it reads and hands in venues](README.md#claude), if `MCP_ENABLED` is on. [Why it is this way](docs/decisions.md#claude).
    - Next, when the owner wants it: patches proposed by Claude. They need a state in which they wait, and exact modes and numbers of channels, which the equipment of a house doesn't have.

## Notes for the next steps

**App integration:**

- [docs/api.md](docs/api.md) is the contract, with the steps for signing in, renewing and publishing. Section 7 of the brief says what the app keeps and how it behaves without a network.
- The brief says `/.well-known/venuebook`; it is `/.well-known/cug`.
- The app is MIT and this is AGPL, so none of this code may go there. That includes `scripts/api-client.py`.
- `VenueFileReader` was written from the app's source, version 1 of the format. If the format changes, change it here too. A newer version is stored but not shown.
- **A space has bars** (`App\Stage\Bar`, a JSON column): what lights hang or stand on, measured like the places of heads in a venue file. `App\Stage\Plan` turns a stage and its bars into a drawing, and `venue/_ground_plan.html.twig` draws it. [Why it is so](docs/decisions.md#bars). A bar can be turned (`angle`, whole degrees, 90 is along the stage): `Bar::direction()` and `Bar::along()` say which way it runs, and `assets/plot.js` does the same for the editor (`direction`, `held`, `step`), so the two have to stay in step. The page for the bars draws what is typed through `app_space_bars_preview`, which saves nothing (`bars_controller.js`). This is in `v1.1.0`. The Slovenian names of the kinds (cug, truss, most, stolp, stojalo, tla) are a first guess that the owner hasn't confirmed. Neither are »zasuk« for the rotation of a bar and »vzdolž odra« for a bar along the stage.
- **Version 2 of the format is agreed with the app's side:** a place and a bar for a head, heads without an address, the size of the stage. [The rules](docs/decisions.md#patches). `App\Patch\Plot` puts the heads on the plan of the patch's space and sorts them by bar, and `patch/_plot.html.twig` shows it on the page of a patch. Writing it is behind `PLOT_EDIT_ENABLED`, off by default and on in `compose.dev.yaml`: `HeadChanges` takes `x`, `y`, `z`, `bar` and an address of null, `PatchManager::edit` refuses them where the setting is off, and `VenueFileEditor::settle` decides the version and the stage after every change. In the browser `heads_controller.js` has a line of place fields for each head and a drawing to drag heads on; where a head that is let go belongs is in `assets/plot.js`, checked by `tests/js/check.mjs`. **Turn it on for a real site only after an app that reads version 2 is released;** the app's side isn't built yet, and its session offered an example file of version 2 for both sides to test against.
- **The app reads, keeps and writes version 2 since its `v0.1.0-beta.3`, released on 1 January 2027.** Its session also names the TestFlight builds 52, 55 and 56. So nothing in the format stands in the way of `PLOT_EDIT_ENABLED` on a real site any more; it stays off by default, and turning it on in production is the owner's decision, once the people there have that app. By the owner's word on 30 December 2026 it is on at the owner's test site, so that lights can be placed on a plot there. The owner placed fixtures there the same day and said the editor works well as it is. The exchange is tried, by the app's session's report of 30 December 2026: its client code against a CUG started from `v1.1.0-beta.2`, in tests and not on a phone, both ways, with heads on a truss turned 90 and one turned 30, a head without an address, and `base_revision` with its 409. Nothing in the format or the API has to change. Two differences that are no fault: the app draws a bar only as far as its heads reach, because the file has neither its length nor its rotation, and it takes a bar for flown from 2 m of height of its lowest head, where this side goes by the kind of the bar. Dragging in the browser was not part of that. The app's example file is in the tests here, see `SampleVenueFile::ofTheApp()`; the app has only been tried against a stand-in for CUG, not against a real one.

**For everything new:**

- `PermissionTest` fails for every new address that changes something until it is covered there, and `SiteTest` has the list of pages.
- A migration that has been in a tagged version is never changed, and each has to work inside a transaction: servers run them by themselves when they start.
- A new kind of record that a crew keeps at a venue or show belongs in `ScopeGuard`, and its files in `PermanentDeleter` and `backup.sh`. The status page counts stored files from the same three tables.
- After a change to `backup.sh`, `restore.sh`, the version of PostgreSQL or where files are stored, run `scripts/check-backup.sh`. It leaves the image `cug:backup-check` behind and nothing else.
- `scripts/check.sh` needs Node in the development image since the check of the JavaScript was added: `docker compose -f compose.dev.yaml up --build --detach --wait`. A new template value in the service worker is fine; anything else of Twig in it, and `tests/js/check.mjs` has to learn to fill it in.

**Shared calendars and notifications:**

- `app:tasks` does the work, every minute in production. In development nothing runs it: `docker compose -f compose.dev.yaml exec app php bin/console app:tasks`.
- `TaskWatch` tells administrators and `/healthz/tasks` when they have stopped. A task that fails every time counts as stopped, so a new task should catch what may go wrong with one calendar or one device.
- `src/Incoming` reads and recognises, `src/Push` writes what is told, and `Notifier` sends it the ways the person chose. The tests use `FakeCalendars` and `FakePushService` instead of real servers.
- A new kind of news is a case in `NoticeKind` with its usual choices, two texts under `notice.kind_…`, and a sender that calls `Notifier::tell()`. The table on the profile page and the saving follow by themselves.
- What happens in a request and is told later goes through `PendingNews`, with how things were before. What depends on the time is a mark on the `Assignment`, set before sending, so a failure can't repeat it every minute.

**Performances without a venue:**

- `Performance::getVenue()` is null for one that isn't at a venue, and `getPlaceName()` says where it is. Use `getPlaceLabel()`, or the filter `where` with the town, wherever a page only names the place. A query over performances joins the space and venue with `leftJoin`, and `ScopePolicy::restrict()` takes `orNone: true` for the venue.
- An event that isn't a show is a `Show` with `isOneOff()` and exactly one performance. Every query that lists shows has to leave them out (`ShowRepository` and `Search::page()` do), and nothing may give one a second performance. Its only page is that of the performance; `/shows/{id}` leads there. `Performance::archive()` and `PermanentDeleter` take both together.
- On the page for many dates the column for the venue takes one too: `typeahead_controller.js` offers what was typed as the last thing in the list, and `once_controller.js` puts it into the field for a place. Without JavaScript all three fields are there.
- In the API only the answer about a show has them, with `place` instead of `venue`, as [agreed with the app's side](docs/decisions.md#the-app-and-the-api). The app doesn't read shows yet.
- »Brez prizorišča, samo za enkrat« is a first wording that the owner hasn't confirmed.

**Who works, and their answers:**

- An `Assignment` is for a user or for a contact, never both; the database checks it. `getPerson()` gives whichever it is, and `Roster` lists whom a crew can put on a date.
- `answerWith()` is the only way to an answer. It notes who gave it, and whether the leads still have to hear of it. `ask()` is the way back, and makes the person hear the question again.
- `AssignmentRepository::handOver()` gives a contact's dates to its account. It runs wherever the two get linked, and once a minute with the tasks, so a new way to link them needs nothing more.
- In tests, `AppTestCase::assignment()` makes one that is answered with a yes. `new Assignment(...)` is a question that nobody has heard yet.
- A new column in a table that `OutdatedDatabaseTest` takes away has to be put back there too: add its migration to `STEPS`.

**Signing in:**

- Three things keep somebody in: the session, the cookie `cug_remember` for local accounts, and `cug_sso` for accounts of the provider, which holds its refresh token. `src/Security/Oidc/Renewal.php` is the only place that spends one. `MaximumSessionAgeListener` asks it when a session is too old, `KeptSignInAuthenticator` when there is none.
- A test that moves the clock has to move the stand-in provider's clock with it: the library checks tokens by Symfony's clock. `FakeIdentityProvider` reads it for that reason.
- Not built: taking the refresh token back at the provider when somebody signs out, and a list of one's own devices for browsers, as there is for apps.
- `ForgottenPassword` writes the link with `DEFAULT_URI`. The context of a letter must not be called `email`; the framework keeps that name.

**Exchanging venues:**

- [docs/exchange.md](docs/exchange.md) is the contract. The reader, the schema and the example are compared by a test, so change them together. A new optional field doesn't need a new version, a changed meaning does.
- A new field of a venue, space or piece of equipment belongs in the record class, `ExchangeReader`, `VenueComparer`, `VenueExporter` and the schema. One of equipment also belongs in `EquipmentTable`.
- Not built: shows, contacts and patches in the file, a ZIP with stored files, and anything automatic between installations. Contacts need a decision about consent first.
- The API doesn't give out the general phone number, email address, links and origins yet.
- A list of places without stage data, such as one from OpenStreetMap, would fit the format, but each venue needs at least one space, and [credits](docs/decisions.md#exchanging-venues) have to be decided again first.

**Board:** a module is a yes or no on `Crew` with a tick on its edit page, as `calendarEnabled` is. With it off, neither the menu nor the crew's page mentions it, and its addresses answer 404.

**Linux Show Player:**

- Read from the source of version 0.6.5 and tried with one real file of that version. Older versions weren't looked at. A `.lsp` file is JSON in UTF-8 with `meta`, `session` and `cues`; `src/Cues` has the rest. Waits and fades are in seconds, durations in milliseconds.
- The file is untrusted, and nothing in it is ever run. Command cues start programs on the show computer: show them clearly, and don't let them be edited.
- Test a changed file by opening it in the real program.
- Real show files stay out of this public repository. The tests use invented ones.

**Claude:**

- It is on in `compose.dev.yaml`. To try it: `claude mcp add --transport http --client-id claude-code --callback-port 8512 cug http://localhost:8081/mcp`, then `/mcp` in Claude Code.
- A tool is a method with the attribute `McpTool` in `src/Mcp`. It gets at records through `Records` only, which asks the voters. Its refusals are texts under `mcp` in the translations, because Claude reads them.
- A new field of the exchange file reaches Claude by itself, through `docs/cug-exchange-1.schema.json`. Its `description` there is what Claude knows about it.
- `symfony/mcp-bundle` and `mcp/sdk` are young. Read their changelogs before raising the minor version; `McpToolsTest` speaks the protocol in both its forms.

**Fixture library:**

- `assets/gdtf.js` counts channels as `gdtf.dart` in the app does, and `LibraryHead` writes the type as the app shares it. If either changes there, change it here too.
- 23 real GDTF files, out of the example rigs below, were opened in a browser, and all their 458 modes had the same number of channels as an independent count. They aren't in this repository.
- Some files of a well-known manufacturer have a zero byte after the last line. CUG accepts them. Whether the app does wasn't tried.
- To try the library without an account, let `GDTF_SHARE_URL` point at a stand-in, as `FakeGdtfShare` does in the tests.

**3D rigs:**

- The format is MVR 1.6, DIN SPEC 15801, with a [public specification](https://github.com/mvrdevelopment/spec) that states no licence. Only parts of it were read. `src/Rig/Sealed` runs inside the lock and must not use Composer or the framework; `src/Rig` is the rest.
- Four examples that the owner named were tried on this machine, [MVR-Stash](https://github.com/JMLutra/MVR-Stash). They state no licence either, so none of them is in this repository, and the tests use invented rigs.
- A new class inside the lock has to be named in `bin/read-mvr.php`. A change in what it prints needs a new `RigReader::VERSION`, otherwise the kept result of the old one is used.

## Not verified

- **Claude was tried with Claude Code 2.1.358 only,** on 1 January 2027, against the development site over HTTP and with invented data. It found the sign-in by itself, signed in through the browser, read a venue, handed in additions to it and a new venue, and left out a person's name and number that were in the question. The same day it was used for real on the owner's testing version, behind an HTTPS proxy: it signed in, read a venue with its patch and performances, compared it with what the house publishes on the web, and handed in 40 changes, which the owner confirmed and which all arrived. Nobody has connected Claude on the web or on a phone, which needs a CUG that is reachable from the internet. That the address and the client of Claude on the web are right comes from Anthropic's documentation.
- **No shared calendar from a real Google, Nextcloud or iCloud account was read.** The tests and a running site used invented files in the same format, and the addresses are converted after what those services document.
- **Notifications were tried in Chromium on a computer only,** where one test notification went through Google's push service and arrived. No phone, iPhone, Firefox or Safari was at hand.
- **The offer to install was tried in a desktop browser that said it was a phone,** and nothing was installed.
- **Whether a link opens the installed app on Android was looked up, not tried.** On the owner's phone a link to the site in the calendar opened the default browser. Nothing in the manifest changes that: Android reads only `scope` for links, which is the whole site, and `handle_links`, the member that would say more, is on hold at Chrome and in no browser. Since Android 12 a link to a site whose app is not verified goes to the default browser; Chrome, as far as its code was read, hands it on to a web app that it installed, and another browser keeps it. Android's documentation gives the phone's own way: the app's *Open by default*, *Open supported links*, *Add link*. The owner was told on 30 December 2026 and has not said whether it helps. The only way that doesn't depend on the phone's settings is a real Android app around the site with verified links, which nobody asked for.
- **No letter has gone through a real mail server.** Invitations and ideas were sent to a mail catcher on this machine, and shows and venues only as far as the tests go. *Preizkus pošte* in Administration tests the real one, and says why it refuses. Whether letters reach the inbox depends on the domain's SPF, DKIM and DMARC, see [README.md](README.md#mail).
- **The address lookup has not worked against OpenStreetMap's public server.** It refused the app's first real request with a 403, "Access blocked", at a time when the app gave only `CUG/dev` as its name. The app now also sends its purpose and the site's address, and leaves the server alone for 12 hours after a refusal. The server says that a block ends after some hours without requests. Everything around it was tested with a stand-in that gave a real answer of that server. To try it: *Poišči po naslovu* on a venue's edit page.
- **No HEIC photo from a real iPhone was at hand.** The ones in the tests were made with libheif: turned, tiled as phones do it, 48 megapixels, and several in one file.
- **No table from Excel or Google Sheets was at hand.** LibreOffice opened a downloaded table and saved it in two ways, and both came back unchanged. The rest was made after what those programs are known to write.
- **The search was tried with a handful of records.** How long it takes with thousands of venues and files wasn't measured; it reads every row.
- The sheet was printed to PDF with Chromium only, not with Safari or Firefox, and not on paper. The sheet for one performance was looked at on the screen and not printed at all.
- **Which Linux kernels are recent enough for rigs** was not tried. It works on 7.0. The log message says 6.2, after what is known about Landlock; an older one may do.
- **No seating plan was imported into a real pretix.** The export is compared with pretix's schema and with the two rules that its import adds. Which versions of pretix show plans in their shop wasn't checked either.
- **Nobody has signed in to the real GDTF Share from here.** That needs somebody's account. It was built after the API's description and tried with a stand-in; without a sign-in the real server answers as described.
- **A changed patch hasn't been opened in the real Unbound 512 app,** neither with a new type nor without one.
- Swiping through photos was tried with made-up touches in a desktop browser, not on a phone.
- Files were exchanged between databases on one machine, not between two installations of different people.
- **No real Nextcloud or Google Calendar has read a calendar link.** The file was checked against the standard by the library that Nextcloud uses, and read from a running site without signing in.
- "Near me" was tried with a made-up position in a desktop browser, not on a phone.
- **No phone has opened a navigation app from here.** The links were checked in a desktop browser that said it was an Android phone, an iPhone and an iPad.
- **The page for Unbound 512 was tried with an invented file of 60 MB,** not with the real app, and nothing was installed on a phone from it.
- The Unbound 512 app has its part for CUG since its `v0.1.0-beta.2`. From here it wasn't tried against a server; the sample script and the tests were, and a real browser showed the sign-in page.
- The venue files in the tests are invented after the app's source. One file that the app itself saved was tried on the owner's machine, with dimmers only: it was read and changed, and everything else in it stayed the same. No real file with moving heads was at hand.
- The publish workflow has run on GitHub for beta tags and for the release 1.0.0. No release candidate and no development version has been tagged; those channels were only rehearsed with a local registry.
- The Slovenian texts were not written by a stage technician. Terms such as *prizorišče*, *obešanje*, *patch* and *naprave* (heads), and the names in the equipment tree, need the owner's eye. The owner has settled two: a DMX universe is *univerza*, and moving heads stay *moving-head*.
- Single sign-on was tested with Authentik 2026.11 over HTTP on one machine, not behind HTTPS.
- **Staying signed in through the provider has met a real Authentik only as far as signing in.** On 29 December 2026 the owner signed in with the tick on a test installation, without trouble. Whether the session is renewed when it ends, and what happens once the person leaves a group or is disabled, has not been seen there. It was built after the OpenID Connect standard and what is known of Authentik: no refresh token without the `offline_access` scope, a new one with every use, and an ID token in each answer, which the library insists on. The tests use a stand-in that behaves so. To try it: the two steps in [README.md](README.md#single-sign-on-with-authentik), sign in with the tick, set `SESSION_LIFETIME=60` and reload after a minute; then take the person out of a group, and then disable them.
- **The link for a forgotten password and the letter to an old address went to no real inbox,** like every other letter. Their pages were looked at in Chromium, at the width of a computer and of a phone.
- Nobody has checked trademarks or Google Play for the name. An unrelated app called CUG is in Apple's App Store, and cug.si, cug.app, cug.io, cug.eu and cug.com are registered.
- **The notice about stopped tasks was tried in a built image before its last change.** Then the site knew from `APP_ENV` that the container runs them; now `docker/entrypoint.sh` says so with `TASKS_LOOP`. Since then only the tests have tried it, and a look that such a variable reaches PHP in development. To try: start the image, run `touch -d '20 minutes ago' /var/lib/cug/tasks-ran` in the container and ask `/healthz/tasks` within a minute.
- **Dependabot's settings can't be tried before they are on GitHub.** Whether it also finds `compose.dev.yaml` will show with its first pull request for PostgreSQL: both compose files have to name the same version.
- The stop and the 30 seconds of an upload, the ring on buttons and the notice after 15 seconds were tried in Chromium on a computer, with made-up delays, not on a phone or a real lighting network.
- **More PHP threads under load were measured in the development container,** with a second server beside the usual one, two threads and slow uploads from the same machine. The production image started and answered with the new settings; nobody loaded it. On a server with two processors, 0.1.0-beta.10 began with one thread instead of four. The start script now counts them itself, which was tried with that second server in development: 16 threads on 8 processors, 5 with a limit of 5. The image check in CI reads the number from the start-up log, so no image is published that begins with another.
- **The status page was seen with the development data:** no backup, tasks that don't run there, no failing calendar. Its warnings were seen in the tests only.
- **Comparing patch versions was tried with invented files and one patch of the development data,** not with a real rig that somebody repatched.
- **The backup check ran on this machine, not yet on GitHub.**
- Only nginx was tested in front of the app. The Caddy and Traefik notes come from their documentation and general knowledge.

## Open questions for the owner

1. The Authentik groups and the crews they belong to, now also for whoever leads each. Until then: `cug-viewers`, `cug-editors`, `cug-admins`.
2. The largest file to expect. Until then: 500 MB.
3. The mail server and domain for invitations, and the address for ideas. Until then nothing is mailed; both work without.
4. For Linux Show Player: whether recordings should be stored too, and which small changes are worth making in the browser.
5. For 3D rigs: whether a file from their own program shows the audience on the right side, and which small changes would be worth making.
