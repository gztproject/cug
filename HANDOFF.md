# Handoff

State on 28 December 2026: **milestones 1 to 3 and 5 to 7, the round after them, crews and maps, the calendar, venue import and export, and the equipment tree are built and wait for review.** The code is public at [github.com/gztproject/cug](https://github.com/gztproject/cug). The newest test release is `v0.1.0-beta.6`, with all of this except milestones 6 and 7.

The [brief](docs/brief.md) is where this started, [docs/decisions.md](docs/decisions.md) says why things are the way they are.

## What changed from the brief

The owner added these after writing it:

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
- **Releases by tag:** a version tag builds the image and moves release channels.
- **Dates as 27. 12. 2026 and times as 14:30** everywhere, whatever the language.
- **HEIC photos,** as iPhones save them, are shown like any other.
- **The app updates its database when it starts,** instead of by a separate command, see [how it behaves](docs/decisions.md#releases).

## Milestones

1. **Venues.** Done, waits for review.
2. **Shows.** Shows, performances, and the cross-references both ways. Done, waits for review.
3. **Patches and API.** Patches with versions and a table of heads, sign-in for the app, the [API](docs/api.md) and a sample script. Done, waits for review.
   After it, on the owner's wish: **crews and maps**, as listed above. Done, waits for review. Then **venue import and export**, see [the format](docs/exchange.md). Done, waits for review.
4. **App integration.** In the Unbound 512 repository, as its own task.
5. **Comfort.** Photo galleries, a [printable venue sheet](README.md#printing-a-venue), equipment import and export as [CSV](README.md#equipment-in-a-spreadsheet). Done, waits for review. Built before milestone 4, which belongs in the other repository.
6. **Seating.** [Seating plans](docs/seating.md) for each space, with export for pretix and as CSV. No ticket sales. Done, waits for review.
7. **Mobile.** [On a phone's home screen](README.md#phones), nearest venue by location, "Is this still current?" with a pause of 6 months after somebody confirms. Done, waits for review.
   - To decide: whether venues can be read without a network, and whether a phone may stay signed in for longer than 12 hours.
8. **Calendar,** a module that each crew turns on for itself, off by default: times and people for performances, a month view, and private links for other calendars. Done, waits for review. [How to use it](README.md#calendar), [why it is this way](docs/decisions.md#modules-the-calendar-and-perhaps-a-board).
   - Many dates on one page, venues found by typing, and assigning people with a right click in the calendar. "Loading time" was taken to mean the crew call, there is no separate time for the load-in.
   - To decide: whether people confirm that they can come, whether changes are mailed, and whether it should also hold what isn't a performance, such as a rehearsal.
9. **Board,** the same kind of module: topics for a crew, perhaps tied to a show or venue. A live chat is not planned, the brief rules out live collaboration and crews have one already. The owner hasn't decided about it yet.
10. **Linux Show Player files,** a small one that can come any time. The owner wants to look at a `.lsp` show in the browser, check it and perhaps change small things, without playing it. The scope below is a proposal that they haven't gone through in detail.
    - First a page for an uploaded `.lsp` file at a show or performance: the list of cues with their details, a comparison of two versions, and checks for targets that no longer exist, follow-ups that are missing or disabled, and audio outside the show's folder.
    - Then small changes: name, notes, colour, waits, fades, next action, order, perhaps volume. Only those values change, unknown fields stay, and the result is a new version.
    - Not planned: playback, adding audio cues, routing, effects.
11. **3D rigs from MVR files,** after Linux Show Player. The owner wants to see a rig on the page, and later make small adjustments. The scope and the order are a proposal that they haven't gone through in detail.
    - First a table of fixtures and flat views from the top and the front, which have to be enough on a phone, and a comparison with the venue's patch: heads that are missing, addresses that differ.
    - Then a 3D view: turn, zoom, layers, and a fixture's details when it is picked.
    - Later small changes: number, name, address, position, hanging position, and a copy of a fixture that is already in the file. Only those values change, everything else stays, and the result is a new version.
    - Not planned: full CAD, realistic beams. WYSIWYG and CAD files stay downloads unless they are exported as MVR.
    - An idea, not decided: a simple stage drawn from the venue's dimensions, with its bars. CUG has no positions of bars yet.
12. **Patch editor.** On the owner's wish, "at some point": change a patch for Unbound 512 on the web and save the result as a new revision. The older revisions stay as they are. The scope is a proposal that they haven't gone through in detail.
    - First the heads: number, name, address and universe, adding, copying and removing them, with a warning for addresses that overlap. Then groups.
    - Only what was changed may differ in the file. Everything else stays, unknown fields too, and the result has to pass `VenueFileReader`.
    - A type with `count` has no channel data on purpose. The editor says so and leaves it alone.
13. **Redesign and review of the whole interface.** Begun, waits for review: the first page, navigation, venue and show pages, lists, the calendar on a phone, the venue form, and the pages of a file, patch, seating plan and crew. Not touched yet: administration, sign-in, and the other forms. [Why it is this way](docs/decisions.md#name-and-look). Logo, colours and typeface are the ones the owner chose earlier.

## Notes for the next steps

**App integration:**

- [docs/api.md](docs/api.md) is the contract, with the steps for signing in, renewing and publishing. Section 7 of the brief says what the app keeps and how it behaves without a network.
- The brief says `/.well-known/venuebook`; it is `/.well-known/cug`.
- The app is MIT and this is AGPL, so none of this code may go there. That includes `scripts/api-client.py`.
- `VenueFileReader` was written from the app's source, version 1 of the format. If the format changes, change it here too. A newer version is stored but not shown.

**For everything new:**

- `PermissionTest` fails for every new address that changes something until it is covered there, and `SiteTest` has the list of pages.
- A migration that has been in a tagged version is never changed, and each has to work inside a transaction: servers run them by themselves when they start.
- A new kind of record that a crew keeps at a venue or show belongs in `ScopeGuard`, and its files in `PermanentDeleter` and `backup.sh`.

**Exchanging venues:**

- [docs/exchange.md](docs/exchange.md) is the contract. The reader, the schema and the example are compared by a test, so change them together. A new optional field doesn't need a new version, a changed meaning does.
- Seating plans aren't in the file.
- A new field of a venue, space or piece of equipment belongs in the record class, `ExchangeReader`, `VenueComparer`, `VenueExporter` and the schema. One of equipment also belongs in `EquipmentTable`.
- Not built: shows, contacts and patches in the file, a ZIP with stored files, and anything automatic between installations. Contacts need a decision about consent first.
- The API doesn't give out the general phone number, email address, links and origins yet.
- A list of places without stage data, such as one from OpenStreetMap, would fit the format, but each venue needs at least one space, and [credits](docs/decisions.md#exchanging-venues) have to be decided again first.

**Board:** a module is a yes or no on `Crew` with a tick on its edit page, as `calendarEnabled` is. With it off, neither the menu nor the crew's page mentions it, and its addresses answer 404.

**Linux Show Player:**

- The format is open, so the brief's rule against proprietary show files doesn't apply. The program is GPL-3.0; none of its code was copied.
- Read from the source of version 0.6.5, not tried with a real file, and older versions weren't looked at: a `.lsp` file is JSON in UTF-8 with `meta`, `session` and `cues`. Each cue has `_type_`, `id`, `index`, `name`, `description`, `stylesheet`, `duration` in milliseconds, waits and fades in seconds, `next_action`, and fields of its own type. A media cue has the address of its audio file in `media.elements`; the audio itself isn't in the file.
- The file is untrusted, and nothing in it is ever run. Command cues start programs on the show computer: show them clearly, and don't let them be edited.
- Test a changed file by opening it in the real program.
- Real show files stay out of this public repository. The tests use invented ones.

**3D rigs:**

- **This needs an exception to the brief, and the owner agreed to one,** on the condition that it is properly sandboxed, see [the decision](docs/decisions.md#files). It covers MVR files only. The GDTF files inside one are zips too, and the owner wasn't asked about those; simple shapes don't need them opened.
- The format is MVR 1.6, DIN SPEC 15801, with a [public specification](https://github.com/mvrdevelopment/spec). The zip has `GeneralSceneDescription.xml`, models (glTF, or the older 3DS) and GDTF files. Only parts of the specification were read. Which programs write it well was not checked.
- three.js is a candidate for the 3D view. Check its licence and version then.
- GDTF files may come with rights of their own: begin with simple shapes, don't fetch any, and don't offer the models in a file for download on their own.
- The owner has no MVR files at the moment, so the tests begin with invented ones. The specification has a folder with examples; look at its licence before using any. Until there are real files, opening a changed one in another program stays unchecked. Real files stay out of this public repository.

## Not verified

- **No letter has gone through a real mail server.** Invitations and ideas were sent to a mail catcher on this machine. *Preizkus pošte* in Administration tests the real one, and says why it refuses. Whether letters reach the inbox depends on the domain's SPF, DKIM and DMARC, see [README.md](README.md#mail).
- **The address lookup has not worked against OpenStreetMap's public server.** It refused the app's first real request with a 403, "Access blocked", at a time when the app gave only `CUG/dev` as its name. The app now also sends its purpose and the site's address, and leaves the server alone for 12 hours after a refusal. The server says that a block ends after some hours without requests. Everything around it was tested with a stand-in that gave a real answer of that server. To try it: *Poišči po naslovu* on a venue's edit page.
- **No HEIC photo from a real iPhone was at hand.** The ones in the tests were made with libheif: turned, tiled as phones do it, 48 megapixels, and several in one file.
- **No table from Excel or Google Sheets was at hand.** LibreOffice opened a downloaded table and saved it in two ways, and both came back unchanged. The rest was made after what those programs are known to write.
- The sheet was printed to PDF with Chromium only, not with Safari or Firefox, and not on paper.
- **No seating plan was imported into a real pretix.** The export is compared with pretix's schema and with the two rules that its import adds. Which versions of pretix show plans in their shop wasn't checked either.
- Swiping through photos was tried with made-up touches in a desktop browser, not on a phone.
- Files were exchanged between databases on one machine, not between two installations of different people.
- **No real Nextcloud or Google Calendar has read a calendar link.** The file was checked against the standard by the library that Nextcloud uses, and read from a running site without signing in.
- "Near me" was tried with a made-up position in a desktop browser, not on a phone.
- The Unbound 512 app doesn't talk to the API yet. The sample script and the tests did, and a real browser showed the sign-in page.
- The venue files in the tests are invented after the app's source. No file that the app itself saved was at hand.
- The publish workflow has run on GitHub for beta tags only. The other channels were only rehearsed with a local registry.
- The Slovenian texts were not written by a stage technician. Terms such as *prizorišče*, *obešanje*, *patch* and *naprave* (heads), and the names in the equipment tree, need the owner's eye.
- Single sign-on was tested with Authentik 2026.11 over HTTP on one machine, not behind HTTPS.
- Nobody has checked trademarks or Google Play for the name. An unrelated app called CUG is in Apple's App Store, and cug.si, cug.app, cug.io, cug.eu and cug.com are registered.
- Only nginx was tested in front of the app. The Caddy and Traefik notes come from their documentation and general knowledge.

## Open questions for the owner

1. The Authentik groups and the crews they belong to, now also for whoever leads each. Until then: `cug-viewers`, `cug-editors`, `cug-admins`.
2. The largest file to expect. Until then: 500 MB.
3. The mail server and domain for invitations, and the address for ideas. Until then nothing is mailed; both work without.
4. For Linux Show Player: two or three real `.lsp` files without the audio, handed over privately, and the version they were made with.
5. For the patch editor: which changes are needed on the web rather than on the phone, whether heads get new types there and from where, and a few real `.u512venue` files, handed over privately.
6. For 3D rigs, once there are any: one or two real `.mvr` files, handed over privately, and the programs they come from.
