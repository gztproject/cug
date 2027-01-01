# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), the versions follow [Semantic Versioning](https://semver.org/).

## [1.2.0] - 2027-01-01

The code of 1.2.0-beta.2. This version changes the tables: the site does it by itself when it starts, so back up first. Nothing in `.env` has to change. Whoever wants Claude to work with CUG sets `MCP_ENABLED=true`, which needs the new `compose.yaml`.

### Added

- A performance doesn't need a venue. *Brez prizorišča, samo za enkrat* (Without a venue, just this once) on its form takes the name of a place and an address instead, for a garden, a square or a stage that stands for one evening. It is in the calendar, on the first page, on the sheet, in other calendars, in notifications and in the search like any other, and the address gives the directions. Nothing is added to the venues, and a venue can be chosen later.

- The page for many dates takes such places too. Type where it is in the column for the venue and choose *samo za enkrat* (just this once) at the end of the list; the address can go below it. A typing mistake in a venue's name is still only pointed out, and never becomes a place by itself.

- What others do in your house can be on the calendar without a show. *Dodaj dogodek* (Add an event), in the calendar and where a venue asks which show it is, takes a name, who organises it, where and when. The event has the same page as a performance, with riders and other files, contacts, notes and the people who work on it, and is in the calendar, at the venue, in other calendars and in the search. It is never among the shows. An event from a shared calendar can be confirmed as one too, and the next one with the same name is then proposed as one.

- An event from a shared calendar can be confirmed without a venue as well, with *Samo za enkrat* (Just this once) under *Uredi in potrdi* (Edit and confirm). Changes that come later keep it that way.

- Claude can work with CUG, if the installation turns it on with `MCP_ENABLED`. It reads what the person who connected it can see: venues with their spaces, bars and equipment, shows, performances and patches. Contacts and files stay out. It can also hand in a venue that it looked up, a new one or additions to one that is already here, with the pages it read. That then waits on the site, and nothing is added or changed until the person has looked at it and ticked what they want. README.md says [how to connect it](README.md#claude).

- What Claude handed in waits for 30 days, several venues side by side, under *Uvozi prizorišča*. The first page and the list of venues say when something is waiting. A file that somebody uploads themselves is kept as before: one at a time, for a day.

### Changed

- The equipment on a venue's page starts folded away. One line says how much there is for sound, light and video and whether something is faulty, and opens the list. It opens by itself for whoever comes from the search or from the links on top of the page.

- In the API the answer about a show has the performances without a venue too, with a new field `place`. For them `venue` and `space_id` are null, which neither could be before. The answer about a venue only gets the new field, which is null there. No version of the Unbound 512 app reads shows, so none of them is affected.

- In the API a performance's show has the new field `one_off`, and so has the answer about a show. It is true for an event that isn't a show; those aren't in the list of shows.

- The description of the exchange file says for each field what it means and in which unit, and has the field `angle` of a bar, which the site wrote and read already.

## [1.1.0] - 2026-12-30

The code of 1.1.0-beta.3. Nothing changes in the compose file, the settings or the tables since 1.0.0.

### Added

- A bar of a space can be turned. With a rotation of 90 it runs along the stage, like a truss by a side wall, and any angle between works too. The stage plan and the plot of a patch draw it from end to end with its name along it. In the patch editor a fixture that is let go beside it lands on it, a typed place stays on it, and the arrow keys move a fixture along it. The API and the exchange of venues carry the rotation as `angle`.

- The page for the bars of a space shows the stage with its bars and draws it again while you type, so that a number can be seen before it is saved. The bar of the row you are in stands out. The drawing stays in sight while the rows scroll, and stands beside them on a wide screen.

### Fixed

- The empty rows at the end of the page for the bars of a space no longer keep it from being saved. The browser asked for a name in each of them, although empty rows are left out anyway.

- Signing in through the identity provider works in Chrome, Edge and other browsers of that family where the server lets people stay signed in (`offline_access` in `OIDC_SCOPES`). The button did nothing there: with the tick for staying signed in it was a form, and those browsers don't let a form's answer lead to another site. Firefox was not affected, and neither was a server without that setting.

- Opening the address `/logout`, typed by hand or from a link, no longer ends on an error page and an error in the log. It leads to your profile, where the button for signing out is, or to the sign-in page if you are signed out already. A visit alone still signs nobody out.

## [1.0.0] - 2026-12-30

The first release. It is the code of 0.1.0-beta.13, the last of the betas before it, which were all numbered 0.1.0.

### Added

- Venues with spaces, contacts, equipment and files; every upload of a file keeps the earlier versions.
- Shows with their contacts and files, and performances that link them to venues. A show lists where it played, a venue lists what played there.
- Lighting patches: venue files of Unbound 512 with all their versions, a table of heads, and a note on each performance of which one was used.
- The heads of a patch can be changed in the browser, also without a connection: names, numbers, universes and addresses, new dimmers and simple LED fixtures, and more of whatever the patch already has. Everything is reviewed before it is published as a new version.
- Moving heads and other fixtures can be added to a patch from a GDTF file, which stays on the device, or found on GDTF Share with one's own account there. The sign-in can be saved, encrypted, in one's own browser.
- Shows of Linux Show Player can be read in the browser: every cue with its notes and what it does, what to check before the performance, and what changed between two versions.
- Rigs from MVR files can be looked at in the browser: from above, from the front, or turned freely, with a table of all fixtures and a comparison with a patch. The files are opened in a locked process, which needs a recent Linux kernel on the server.
- An API for apps, with sign-in through the browser and a list of connected devices. No released version of the Unbound 512 app uses it yet.
- A page that says what the Unbound 512 app is, where people download it for Android. An administrator uploads each version.
- People can add a picture of themselves. Until then a badge shows their initials, also in crews and beside whoever works on a performance.
- Venues have a postal code. Addresses that already contain one stay as they are.
- Crews with their own page, where whoever leads one invites people and sets their rights. Everybody is in at least one.
- Invitations by mail, with a personal note, or as a link to pass on.
- A test email for site administrators, which says why a mail server refused it and what to check.
- A calendar that each crew can turn on: call, start and end of performances, who works on them, and private links for Nextcloud, Google and other calendars.
- Several dates of a show on one page: days, venues, times and who works. What is usual is entered once and fills whatever is still empty, so only the exceptions have to be typed. All of them go to the calendar together.
- Venues are found by typing any part of the name or town, without accents, wherever one is chosen.
- People are assigned straight from the calendar, with a right click on a performance or a click on the names in it.
- A crew can claim a venue as its own. After a site administrator confirms it, only that crew changes it.
- Contacts can be linked with users.
- Maps: pick a venue's place by hand, by address or from the phone, see all venues on a map, and what is near.
- Export and import of venues as a file, to share them between installations. A preview shows what is new, what differs and what may already be here, and nothing is replaced unless it is chosen. `app:venues:import` does the same from the console.
- Venues have a general phone number and email address, links to documents elsewhere on the web, and where imported data comes from.
- CUG can be put on a phone's home screen. Pages that were opened stay readable without a connection.
- Photos can be taken straight from a venue or show, and shared from the phone's gallery. They wait on the phone if there is no connection.
- The search field suggests venues, shows, contacts, equipment and patches while one is typing.
- Whoever ticks it stays signed in for 30 days after their last visit. With `offline_access` in `OIDC_SCOPES` that also holds for accounts of the identity provider, which is then asked about them every time a session ends.
- *Pozabljeno geslo?* (Forgotten your password?) on the sign-in page, where mail is set up: a link by mail that signs in once, after which a new password is chosen without the old one.
- When the email address of an account changes, the old address is told.
- *Primerjaj različici* (Compare versions) on a patch: which fixtures are new, gone, moved, renamed or of another type between any two of its versions.
- *Administration, Stanje* (Status): when the regular tasks last ran, when the last backup was made, how much room is left, which shared calendars can't be read, and how mail and sign-in are set.
- `scripts/backup.sh --keep N` keeps the newest backups and removes older ones. `scripts/check-backup.sh` tries a backup and a restore in an installation of its own.
- A first page for today: where your crews go next, when and with whom, the way there, whom to call, what is near and which reported changes wait for you. The list of venues has moved to `/venues`.
- The list of shows says when and where each one plays next.
- "Is this still current?" isn't asked for 6 months after somebody has confirmed a venue.
- Seating plans for each space: rows are typed as short lines and drawn at once, with aisles, missing seats, wheelchair places and restricted views. They can be exported for the ticketing system pretix, and as a table, and go along when a venue is shared with another CUG.
- Equipment is sorted into sound, light, video and other, with kinds such as fixtures, consoles or microphones in each. The free text stays, and is now optional. Equipment from before is listed as not sorted yet until somebody chooses its category.
- "I have an idea" on every page, kept in Administration and mailed.
- Venues, shows, patches, contacts and files are visible to everyone signed in, to a crew, or only to their owner.
- "Is this still current?" on every venue. The crew that keeps the venue decides about reported changes.
- HEIC and HEIF photos, as iPhones save them: with a thumbnail, and shown as JPEG in every browser. The original stays as it is. Those uploaded earlier are shown too.
- Photos open over the whole screen, with buttons, arrow keys and swipes to the next one. Phones get a copy that fits a screen instead of the original.
- A sheet to print for each venue: address, access, stage, and as chosen contacts, equipment, patches and photos.
- Equipment as a CSV table for Excel, LibreOffice or Google Sheets, and back. A preview shows every change before it is saved.
- Local accounts and single sign-on through OpenID Connect, with rights from groups.
- Search across venues, shows, patches, contacts and equipment, activity log, administration, dark and light theme. Slovenian first, with English as the second language.
- Backup and restore of the database and files together.
- Images for version tags, with the channels `latest`, `rc`, `beta` and `dev`.
- Shared calendars from Google, Nextcloud, iCloud and others, for one show or for a crew. Shows and venues are recognised, and every event waits until whoever leads the crew confirms, edits or rejects it. Later changes wait as well.
- Notifications on phones and computers: when somebody assigns you to a performance, and for whoever leads a crew, when something new comes in from a shared calendar.
- A show or venue can be sent by email to somebody without an account, with chosen parts, files and contacts. Contacts are left out unless they are ticked, photos lose the place where they were taken, and the sender confirms that they may share it.
- Phones and tablets are asked once whether to install CUG, with a button or with the steps for that phone.
- A testing version says so in a banner on every page, with a link to the real one: `TEST_SITE`, `TEST_SITE_TEXT` and `REAL_SITE_URL`.
- Site administrators are told on every page when the regular tasks have stopped, which send notifications and read shared calendars. `/healthz/tasks` says the same to a monitor.
- An upload can be stopped, and one that stalls says so instead of waiting for ever.
- *Moj profil* (My profile) has links to its parts, as venue pages do.
- The first page and a performance that is still to come say what went wrong at that venue the last time.
- A performance is an option, confirmed or cancelled. Lists, the calendar and the links for other calendars say which, and a cancelled one stays where it was instead of vanishing. Several dates can be entered as options at once. The API has it as `status`.
- The first page begins with where you work yourself, with your task, also when the crew is somewhere else before that.
- A contact can be saved to the phone's own contacts, and one performance to a calendar.
- On *Moj profil*, people change their own name, email address and language. A new address takes the password. Whoever signs in through the identity provider changes name and address there.
- A link that is shown once has a button that copies it, and a new calendar link goes into the device's calendar with one tap.
- Equipment without a category gets one from a list beside it, without opening each.
- A venue's page has the button that calls its contact, as the first page does.
- Whoever is put on a performance is asked whether they can come, and answers with one tap: *Pridem* (I'm coming) or *Ne morem* (I can't), with a reason if they like. Until then they count as not answered, and lists, the calendar and their own calendar link say so. A no goes to whoever leads the crew as a notification.
- Whoever leads a crew can enter an answer for anybody, for example after a phone call, or ask again. The first page lists who hasn't answered and who can't come.
- More is told about one's work: that a performance is cancelled, confirmed, somewhere else or at another time, that it moved to another day, that one was taken off it, a reminder the evening before, and once more after two days if an answer is still missing. Whoever leads a crew hears a week before a performance who hasn't answered.
- *Kaj ti sporočimo* (What you are told) on *Moj profil*: everybody chooses for each kind of news whether it comes as a notification, by email, both or not at all. Mail is on to begin with only for being put on a performance, for changes to it, and for somebody who can't come.
- The search also finds people by what they are at a venue or a show, such as *hišni tehnik*, files by their title, kind and file name, and performances by their notes and by what went wrong. A venue's name finds its contacts as well.
- A result whose name doesn't say why it was found shows the words around what was found, and which field they are from.
- The `/` key goes to the search field from anywhere on a page.
- The list of venues can be narrowed to *Naša* (Ours), *Dolgo nepreverjena* (Not checked lately) and *S patchem* (With a patch).
- *List za izvedbo* (Sheet for the day) on a performance: the show, the day and the times in large type, who works with their tasks, the notes, what went wrong there the last time, and then the venue with its contacts and stage, on A4. Who works is on it only for the crew itself.
- On a phone the calendar lists the next dates after the month it shows, so that it doesn't end with the last day that has something.
- People who work with a crew without an account: a contact of the crew is marked as such, and can then be put on performances like a member. Whoever leads the crew enters their answer. Once they have an account, by invitation from that contact or by saying *To sem jaz* (That's me) on the first page, what was entered for them is theirs.
- The bars of a space: fly bars, trusses, bridges, booms, stands and places on the floor, each with its distance from the front edge of the stage, length, height and load. They are drawn on the stage plan, listed on the venue's page and on the sheet to print, and go along in the exchange of venues and in the API. Many fly bars of a kind are added at once.
- The lighting plot of a patch: where a venue file says where its heads are, they are drawn on the plan of their space, all together or only what is flown or what is on the floor, and listed bar by bar as they hang, from the left to the right. A head that moved shows in the comparison of two versions.
- Where a server allows it with `PLOT_EDIT_ENABLED`, the patch editor takes where a fixture is, how high and on which bar, and fixtures that have no address yet. A measured bar fills in its distance from the edge and its height. Such a patch is version 2 of the venue file, which an app from before it doesn't open, so the setting is off at first.
- With the same setting the patch editor has a drawing of the stage on which fixtures are dragged to where they are. Near a bar a fixture takes hold of it and gets its name and height. Fixtures without a place wait in a list under the drawing and are put on it with one click each, and the arrow keys move one by 5 cm.

### Changed

- The page about Unbound 512 no longer says that the app is only for Android. It says how to get it on an iPhone or iPad: through TestFlight, by invitation, step by step, with what doesn't work there yet and how to say how it went.
- A performance over several days is told once in the calendar, on its first day. The days that follow have one line that says which day of how many it is.
- *Pot do tja* (Directions) opens the phone's own navigation app. On a computer it opens OpenStreetMap, as before.
- The badge with the initials or picture leads to one's own page, which is now called *Moj profil* (My profile) instead of *Račun*.
- Venue and show pages show only what there is, with links to their parts that stay on top. What is still missing is listed once, at the end. Performances to come are apart from past ones.
- On a phone, the navigation has signs and the calendar begins with today.
- The form for a new version of a file or patch is folded away until somebody opens it.
- The health check answers `database outdated` in one line also when the request carries a session.
- Putting somebody on a performance is now a question to them. What was assigned before counts as a yes. Whoever puts themselves on one has said yes already. When the day of a performance changes, everybody on it is asked again.
- File sizes and the measures in an import have a decimal comma in Slovenian.
- Wide screens are used: lists read like tables, related parts of a page stand side by side, and forms are in the middle instead of at the left edge.
- Files and photos are sorted by title, with "Oder 2" before "Oder 10".
- Dates are written as 27. 12. 2026 and times as 14:30 everywhere, in both languages and also in forms, whatever the browser's language is.
- The database is updated when the app starts, completely or not at all. The separate command is no longer needed. If the update fails, the pages and the log say what to do.
- Adding a user in Administration sends an invitation. Administrators no longer choose a password for somebody new.
- Site administrators see the site like anybody else until they switch on the administrator view on their account page.
- A form that comes back with a mistake opens at the first one, and a screen reader says the mistake with its field.
- Leaving a page with something typed into a form asks first.
- On a phone a seating plan keeps its size, so that the seat numbers can be read, and is moved about with a finger.
- A button shows that its form is on its way, and the page says so when the server hasn't answered after 15 seconds.
- In the calendar, the menu of people says when a tick is saved. One that wasn't saved is marked on the performance, also after the menu is closed.
- *Pošlji po e-pošti* (Send by email) is only offered where the server can send mail. Site administrators still see it, and are told what is missing.
- On a phone, the buttons under the name of a venue or performance keep to one line and move sideways.
- The red of mistakes is lighter on the dark theme, so that it can be read on panels too. Options in lists, folded parts and choices are easier to hit with a thumb.
- Leaving the page stops an upload that is still on its way.
- Signing out takes the token of the page it comes from, so no other page can do it for somebody.
- The regular tasks run as soon as the container starts, and one that hangs is stopped after ten minutes.
- The image reads the framework once when it starts and no longer looks whether its files have changed. The first page, the calendar and its links for other calendars ask the database less often, and a venue's page reads only the venues around it.
- The server starts with two PHP threads for each processor and adds more while requests wait, so a few slow uploads no longer hold up everybody else's pages. `PHP_THREADS` and `PHP_MAX_THREADS` set other numbers.
- The checks read every script of the site and test how the channels of a fixture file are counted. The development image has Node for that, so build it again.
- **For existing installations:** somebody who is in no crew can't use the site any more. Put them in one in Administration. Site administrators who were editors in a crew now lead it.

### Fixed

- Links to a place on the same page fetched the whole page again.
- *Shranjeno* (Saved) and other messages showed again after going back to a page.
- Without a connection, the notice about it covered the links to the parts of a page.
- In the form of a performance, the three times didn't stand on one line.
- Printing a page with the dark theme made the margins black.
- Administration showed times in UTC instead of the site's time zone.
- A mistake in `MAILER_DSN`, such as an unescaped `#` or `/` in the password, broke the invitation page.
- A new version on tables that weren't updated yet showed "Oops! An Error Occurred" and filled the log.
- A venue that only its owner sees could not be edited once it had a contact or file that a crew keeps.
- 0.1.0-beta.10 started with a single PHP thread instead of two for each processor, and added the others only while requests waited.
