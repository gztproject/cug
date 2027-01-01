# Decisions

What was decided while building CUG, and why. The [brief](brief.md) has the decisions that were made before.

## Name and look

The project is called **CUG**, with `cug` as the technical name: the word Slovenian stage crews use for a fly bar. The brief used the working name Venuebook, and spelled out two things that change with it:

- The groups are `cug-admins`, `cug-editors` and `cug-viewers`.
- The address that the phone app looks for is `/.well-known/cug`, not `/.well-known/venuebook`. The app's side of the contract has to say the same.

The letters hang from a fly bar, the U lower and lit. Colours have one job each: amber for the main action, blue for links and information, red only for faults and mistakes. So a button that deletes for good isn't red; the page around it explains and asks. Amber is too pale for letters and lines on the light theme, so those are `#8a5a00`. Links and mistakes are darker there too. All text has a contrast of at least 4.5 to 1.

What a page is for comes first on it, and everything else is quieter:

- **The first page says where the crew goes next:** the show, the venue, the times, who works, and buttons for the way there and for calling somebody. After that come the next dates, what is near, and reported changes that wait for an answer. It hangs from a bar on two ropes, as the letters do. That is the only ornament.
- It shows only what the user's own crews and the user have on. What others share is for reading, and nobody has to be there. Times and names belong to the calendar, so without it there are only days.
- **A part of a page with nothing in it isn't shown.** What is missing is named in one place at the end, with a link for whoever may add it. A new venue is therefore a short page and not eight empty headings.
- Links to the parts of a long page stay on top and mark the one being read. They only name parts that exist.
- "Is this still current?" stands after the access, the remarks and the stage, because that is what there is to compare. Reported changes stay at the top.
- What is still to come and what is over are two lists. The first leads with the day, soonest first.
- Beside a heading there is a quiet link with a sign. A framed button is for what somebody came to do, and amber only for one thing on a page.
- A form for something rare, such as a new version of a file, is folded away. It opens by itself when it has a message to show.
- **A venue's equipment starts folded away,** because it is the longest part of the page and isn't needed on every visit. The line that opens it says how much there is of what, and whether something is faulty. A link that leads there opens it, and it stays open for whoever goes to a form from there and back.
- A sign always stands beside a word, or has a name that a screen reader says.
- **A form that comes back with a mistake opens at the first one,** with the cursor in that field. Otherwise the page stands at its top and looks as if nothing were wrong.
- **Leaving a form asks only about what was typed.** A tick or a choice is quickly made again, and a question on every page would soon be answered without reading. The patch editor keeps a draft by itself and doesn't ask.
- While a form is on its way its button turns a small ring, and after 15 seconds without an answer the page says that it is still waiting. Nothing is given up by itself: the server may have the form already, and sending it again could save it twice. Only uploads are stopped, after 30 seconds in which nothing moved, because they can be sent again without harm.
- On a phone, the buttons under a venue's name keep to one line and move sideways, as the links to the parts of a page do. Three lines of them pushed everything else off the first screen.
- On a phone the calendar begins with today, and a tick brings back the days before.
- The country is written in the list of venues only if there is more than one, and a town isn't repeated after a name that contains it.

On a wide screen, pages that are read use the width and pages that are filled in don't. Forms and short messages are one column in the middle (`narrow`). Elsewhere, sections marked `half` stand in pairs, in the order they have on a phone, and one without a neighbour takes the whole width. A list turns into columns when it is wide enough itself, whatever the screen.

## Who may do what

A record is a venue, a show, a patch, a contact or a file. Each has an owner, who made it, and belongs either to a crew or to its owner alone. Whoever it belongs to is its *keeper*. Separately, it is either shared with everyone who is signed in, or not. That gives the three choices in the forms: everyone, one crew, or only me.

| The record | Sees it | Changes it | Deletes it for good |
|---|---|---|---|
| A crew's, shared | everyone signed in | that crew's editors | site administrators |
| A crew's, not shared | that crew's members | that crew's editors | site administrators in that crew |
| One person's, shared | everyone signed in | that person, while an editor in some crew | site administrators |
| One person's, not shared | that person | that person | that person |

- **Contacts are the exception:** whoever may change a contact may also delete it. They are personal data, and a crew without an administrator would otherwise have no way to remove somebody.
- Spaces and equipment are part of their venue and follow its rules. A file, patch or contact at a venue or show has its own keeper, so your crew can add its own private plans to a venue that another crew keeps. A file is never visible to somebody who can't see what it belongs to.
- **Site administrators don't see other crews' private records.** They can add themselves to a crew, and the activity log shows it. What they may delete, they may delete only in the administrator view.
- Viewers can do two things besides reading: keep records that only they see, and answer "Is this still current?". They can't change anything that somebody else sees.
- A venue or show can't be made private while others keep something there: contacts, files, patches, or shows that played at the venue. They would lose sight of their own records.

The rule is in one class, `App\Security\ScopePolicy`, once for objects and once for queries. `RecordVoter` applies it. `ScopePolicyTest` checks this table and `PermissionTest` sends the requests directly.

## Sending a show or venue to somebody outside

- **It is a letter with everything in it, and not a link.** A link would be a way into the site without signing in, which somebody would have to look after, end and explain. The price is that files may have only 15 MB together, because most mailboxes refuse more than 25 and files grow by a third in a letter.
- **Whoever sees a record can send it.** They could copy it into a letter of their own too. This way they only have what they see, and are told what to think about.
- **People are left out until somebody ticks them,** one by one, and then only with their name, role, organisation, phone and email. Notes about them, who works, and notes and problems of performances can't be sent from here at all.
- **The sender is responsible,** and confirms that each time. The letter names them, and a reply goes to them.
- Photos go as copies without what the camera noted, because that often includes the place and time.
- The activity log has who sent what, but not to whom. The recipient never agreed to be in it.
- The message can't hold web addresses, for the same reasons as an [invitation](#invitations).

## A testing version

- **It is a setting of the server and not of the database.** Data is copied between installations, and then neither may start to say the wrong thing.
- The banner is on every page, also before signing in and in Administration, and can't be closed. Somebody who enters real data in the wrong place loses it.

## Crews and who leads them

An organisation and a crew are the same thing here. The site calls it *ekipa*.

- **Three rights in a crew:** read, change, lead. Each includes the ones before it. Whoever leads a crew invites people, sets their rights and removes them. That doesn't reach beyond the crew.
- **Everybody is in a crew.** Somebody who isn't, for example after being removed from their last one, gets one page that says so and their account page. Their own private records come back with the next crew. Apps get the problem `no-crew`.
- **Somebody always leads a crew.** The last one can't leave or step down until there is another. A site administrator can change that.
- A right that comes from a group at the provider can't be changed on the crew's page, because the next sign-in would undo it.

## The administrator view

A site administrator usually works in a crew too, and doesn't want everybody else's crews in the way. So being an administrator changes nothing until they switch on their view. In it they see all crews and their members, the claims for venues and Administration, and may delete permanently. A bar at the top shows it all the time. It ends with the session.

It isn't a way into other crews' private records: those stay hidden there too. And what other crews share with everyone is visible without it, because that is what sharing means.

## Invitations

- There is no open registration. **An account begins with an invitation,** also when a site administrator adds somebody. So everybody chooses their own password, and nobody else ever knows it. Two ways are left beside it: the provider, where the groups decide and no invitation is needed, and the console command for the first administrator.
- Whoever was invited isn't a user until they come. Until then they are in the list of open invitations, in Administration and on the crew's page.
- An invitation never makes somebody a site administrator, because a link can reach the wrong person. That right is given afterwards.
- **The link is what counts, not the address.** Whoever has it can accept it, once, within 14 days, with any account. People often have another address than the one others know. The database has only a hash of it, so it can't be shown again, only replaced.
- **It works without mail.** The page shows the link once, and says whether the letter was sent.
- An invitation never takes a right away from somebody who already has a higher one.
- The letter greets the person by name, can hold a few personal words, and a reply goes to whoever invites. The words aren't stored. Web addresses are refused in them, because they send letters to the spam folder, and because nobody should be able to send strangers elsewhere in the site's name.
- A name and address that nobody answered are deleted 30 days after the link ends, and at once when the contact they came from is deleted.

## Test email

- The page guesses the cause from the server's answer and always shows the answer as well, because every server words it differently.
- Of what CUG sends to the server it repeats only commands that can't hold a secret, and replaces the rest with "…", also where the server repeats it. So a new way of signing in can't leak a password.
- The answer isn't logged, because it can hold somebody's address.
- A mistake in the mail settings never breaks a page. Invitations then work as they do without mail.

## Venues with an owner

A crew can say that a venue is theirs, and a site administrator confirms it. Then only that crew changes the venue, and the page says so.

- Only a venue that everyone sees can be claimed, and it stays shared while it has an owner. Otherwise an owner could hide a venue in which others keep their records.
- **Records of other crews stay theirs:** shows, patches, contacts, files. The owner doesn't see the private ones.
- An open claim changes nothing. Confirming one refuses the others for the same venue.
- The owner or a site administrator can end it. The crew then still keeps the venue, but others can claim it.

## People and their pictures

- **A badge stands for a person,** with a picture or two initials. In Slovenian *Račun* (Account) reads like an invoice, so the page is called *Moj profil*.
- **Only a square of 256 pixels is kept,** without the original and its metadata. It is in the database, so it is in the backup and goes when the user is deleted.
- Everybody who is signed in can open a picture whose address they know, and the address changes with each picture. The activity log doesn't mention pictures.

## Contacts who are users

A contact can be linked with a user, and a user can have contacts, but neither needs the other: a house technician without an account is still a contact. The form offers only people from one's own crews. An invitation can start at a contact, and links the two when it is accepted. Deleting the contact doesn't touch the user.

A contact that a crew keeps can be marked as somebody who works with that crew. Only whoever leads the crew can mark it, since it puts a name on the list of people to assign. [The calendar](#modules-the-calendar-and-perhaps-a-board) says what follows from it.

## Maps

- **Leaflet with OpenStreetMap's pictures.** Free, without a key, and any other server with the same scheme can take its place. The library is served from here; only the pictures come from outside. Leaflet 2 is still a beta.
- **The address lookup goes through the server,** so the public server doesn't see who asks, and its rules are kept in one place: one request a second, answers remembered, no suggestions while typing. When it refuses, it is left alone for 12 hours.
- **The address is four fields:** street and number, postal code, town and country. The town is on its own because lists, search and the comparison of venues use it. Addresses entered before that weren't taken apart, because a guess could damage them.
- **Directions open the phone's own navigation app.** On Android that is a `geo:` link, which any navigation app can answer. iPhones don't know it, so they get a link that opens Apple Maps. A script changes the link, so without JavaScript it leads to OpenStreetMap, as on a computer.
- If the address isn't found, the name of the house is tried, then only the town. The page then says that the place is rough.
- **What is near is worked out in the browser.** The person's location is never sent to CUG.
- Nothing needs the map. The two number fields work without it, and `MAPS_ENABLED=false` removes it.

## Ideas

Every page has a link for sending an idea. It notes the page, without anything after the `?`, because that can be a name somebody searched for. The idea is stored and mailed to `IDEAS_TO`; that is a setting because this code is public.

## Modules: the calendar, and perhaps a board

A module is something that a crew turns on for itself, off by default, so that a crew that only wants venues sees nothing of it. The calendar is the first. It is a yes or no on the crew, not a system for modules; that can come when there are more of them.

- **The calendar has no events of its own.** It shows performances, which already link a show, a venue and a day. Turning it on adds times to them and the people who work. A rehearsal or a meeting has no place in it yet.
- **Whoever leads the crew assigns people,** as the owner asked. Editors plan the performances.
- **The menu in the calendar saves every tick at once,** without a button. Somebody taken off by mistake gets their task back as long as the menu is open. The names are a link as well, because phones and keyboards have no right click.
- **Who works is the crew's own business.** Others don't see it, even on a show that is shared with everyone. An assignment belongs to the crew that made it: if the show moves to another crew, that one doesn't see the names, and if it comes back, they are there again. Somebody who has left the crew stays on what they did, marked.
- **Times belong to the site's time zone,** `APP_TIMEZONE`, and are stored as they were entered. One zone for all is enough for crews that work in one country, and it is what the posters say. An end before the call or the start means the next day.
- A performance over several days has one set of times. Other calendars get it as whole days with the times in the text, because each day can differ.
- **A run is told once in the month,** where it begins, and the days that follow have one line with which day of how many it is. The whole card comes again on the first day of the page and on today, because that is where a list on a phone begins. A bar across the days was considered and left out: the month is a list of days on a phone and a grid on a wide screen, and a bar would have needed a second way of laying both out.
- **Below the month a phone lists the next five dates of the half year after it.** There a month is a list of the days that have something, and it used to simply end. A wide screen shows the list only when the month is empty, because its grid has the next month one click away.
- If nobody entered an end, other calendars get none, rather than one that CUG made up.
- **Links for other calendars are the only thing that can be read without signing in,** because Nextcloud and Google can't sign in. The address holds 32 random bytes, of which the database has only a hash. Each person makes their own, can replace it, and sees when it was last read.
- **A link never shows more than its owner sees.** That is asked again every time it is read. When there is nothing left to show, the answer is an empty calendar and not an error, since programs keep what they had after an error. After the link is replaced or removed, it is "not found".
- The file leaves the site and ends up with whoever runs the other calendar. It therefore has no names of colleagues, notes, problems or contacts, only a link to the page that has them.
- An archived show loses its future performances from the calendar, and keeps those that were.
- `sabre/vobject` writes the file, under the BSD licence. Nextcloud uses the same library. The tests read every file back with it and check it against the standard.

- **Being put on a performance is a question,** as the owner asked: that is how crews work now, by phone. There are three states, not answered, comes and can't come, and not answered is said everywhere, because that is what somebody has to act on. A reason for a no is optional and only the crew reads it.
- **Whoever leads the crew can enter any answer for anybody.** A call is still the quickest way to ask, and the calendar should then say what was agreed. Who entered an answer is stored. What a lead entered isn't sent to leads as news.
- **Only a no is told to the leads.** A yes is the ordinary case and is read in the calendar; a notification for each would be thirty on a planning day.
- **A new day asks everybody again,** because what they said was about another day. New times, a new venue or a cancellation don't: the person is told instead.
- **What was assigned before this existed counts as a yes.** Otherwise every crew would begin with a calendar full of open questions about dates that were agreed long ago.
- **Somebody who can't come is no longer "mine":** not in their own calendar link, not in their filter of the month, not as their next call. Somebody who hasn't answered is, as tentative, so that the date isn't given away meanwhile.
- **Answering takes a sign-in.** A notification opens the page with the two buttons. A link that answers by itself would be a second thing readable without signing in, and mail programs open links on their own.
- **People without an account are contacts of the crew,** marked as working with it. Nothing new had to be invented for their phone number, and the lead who puts them on a date is the one who calls them. They are told nothing and can't answer themselves.
- **An account takes over what was entered for its contact,** with the answers as they stand: when the contact is linked to a member of the crew, when an invitation that started at the contact is accepted, or when the person says so themselves. That last offer appears only to a member of the same crew with the same name or email address. A crew's own members can already see its contacts, so it gives away nothing, and whoever leads the crew can undo it on the contact.

Not decided: whether it should also hold what isn't a performance, such as a rehearsal, and the board. [HANDOFF.md](../HANDOFF.md#milestones) has the list.

## Shared calendars

Crews get their dates in calendars that others keep, one for each show or one for all of a crew's work. CUG reads both.

- **Everything waits for review,** as the owner asked. An event is somebody's free text, and a guess that goes straight into the calendar sends people to the wrong town. Several can be confirmed at once only if both the show and the venue were recognised.
- **It reads iCal addresses and doesn't sign in to Google.** One way works for Google, Nextcloud, iCloud and the rest, and needs no app registered at Google and no access to somebody's whole account. The price: the secret address has to come from the calendar's owner, and private Nextcloud calendars need a public link.
- **The address is a key,** so it is stored encrypted with `APP_SECRET`, never shown again and never logged.
- **The server fetches an address that somebody typed,** so it refuses addresses in its own network, also after a redirect. `CALENDARS_ON_LOCAL_NETWORK` allows them where the calendar server stands next to CUG.
- **Only whoever leads the crew sees the events.** A shared calendar can hold what isn't meant for everybody, and the crew sees a performance once it is confirmed.
- **Venues are compared by name and town, without accents.** A town with one known venue proposes that one and says that it is a guess. What was decided once for a text such as "KD" counts the next time.
- **A confirmed performance is the crew's own.** If the event changes or disappears, CUG shows what is different and asks. Otherwise a mistake in somebody else's calendar would move the crew's.
- **A place can be taken from an event for that date only.** From then on a change of the event keeps it that way: a new time never makes a venue of it, and a new place is again only a place, unless it is a venue that CUG knows.
- Repeated events are read one by one, up to 18 months ahead and at most 1000. Decisions about past events are forgotten after a year.
- It only reads. Nothing about the crew goes back into the shared calendar.

## Notifications

- **They are Web Push,** which browsers have built in, so there is no account with another service. The text is encrypted for the device; the browser's maker only learns that something was sent, and when.
- **They tell what somebody has to act on or be somewhere else for:** being put on a performance, a change to it, being taken off, the evening before, an answer that is missing, and for whoever leads, somebody who can't come and events that wait for review. Nobody is told what they did themselves.
- **Everybody chooses for each kind of news how it comes:** as a notification, by mail, both or not at all, in one table on the profile page. Only what differs from the usual is stored, so the usual can still change for everybody who never touched it.
- **The usual is every notification except a yes of somebody else,** which changes nothing for whoever reads it. **By mail only three things:** being put on a performance, a change to it, and for whoever leads, a no. Those must not be missed by somebody who never turned notifications on. The reminder by mail is for whoever asks for it, as the owner said.
- They wait until two quiet minutes have passed, ten at the most, so that planning a whole month sends one and not thirty. A change says how things are now, compared with what the person last knew: a date cancelled by mistake and put right in that time is never told, and neither is somebody taken off and ticked again.
- **What is noted is what was saved, not which form was used,** because a performance also changes when a shared calendar does. `TellWorkersListener` watches the day, times, venue, status and archiving, and nothing else: notes are read on the page.
- **A new day is told as the question that follows from it,** with the day it was before, and not as a change on top of that.
- **Those that come because of the time come once and never at night.** The reminder between 18:00 and 22:00 the evening before the first day, not to somebody who was told about the date that afternoon. A missing answer once more after two days, and to whoever leads once the performance is a week away, both between 9:00 and 20:00. The hours are those of `APP_TIMEZONE`.
- **Mail is the same text with a link,** and says which choice sent it and where to change that. Nothing can be answered from the mail itself, see [the calendar](#modules-the-calendar-and-perhaps-a-board).
- **Each device is asked for separately,** in the installed app once and otherwise only on the account page. Browsers block sites that ask too often.
- A device that the push service no longer knows is forgotten, and signing out removes it, because the next person at that device shouldn't read about somebody else's work.
- A loop in the container runs `app:tasks` every minute. Cron or a message queue would be one more thing to set up, for something that may be a minute late.
- **Tasks that have stopped don't make the container unhealthy.** A proxy would then stop sending people to pages that work, because of notifications that don't. Site administrators read it on every page instead, and `/healthz/tasks` is there for a monitor. The time of the last run is a file beside the stored files, so one container can run them for all.

## Shows and performances

A performance is one show in one space, on a day or a run of days. It is the link between the two: the show lists where it played, the venue lists what played there, and both lists lead to the same page.

- **A performance belongs to its show.** Whoever may change the show may change it. To see it, you have to see the show *and* the venue. On a shared venue, other crews don't learn that a private show played there; on a shared show, they don't learn about a private venue.
- That includes *what went wrong*. If other crews should know something about the venue itself, it belongs in the venue's remarks, or in the answer to "Is this still current?".
- **A show can only play where everybody who keeps it sees the venue.** Otherwise part of a crew would miss some of its own performances. For the same reason, a show can't move to a crew that can't see every venue where it played.
- **A performance can be without a venue,** as the owner asked, for what happens once and leaves nothing to look up: a garden, a square, a stage for one evening. It then has the name of a place and an address as plain text. A venue for each would fill the list, the map and the search with places that nobody goes to again, and a venue that is hidden from all lists would be a second kind of venue that every page has to know.
- It has one or the other, never both, and the database checks that. So nobody has to ask which of the two counts. Who changes their mind chooses a venue and clears the place; the form says so and clears nothing by itself.
- **There is nothing that could hide such a place.** Whoever sees the show sees it, also on a show that is shared with everyone, and the form says that. A letter to somebody outside has its name without the address, as it has for venues.
- **Among many dates a place is never taken from a typing mistake.** The list for a venue ends with what was typed, "samo za enkrat", but only a click or the arrow keys choose it. Leaving the field with something that is no venue says so, as before.
- **An event doesn't need a show of its own,** as the owner asked: what others do in the house is only on the calendar, but takes riders, contacts and people like anything else. It is stored as a show that is marked as happening once, with one performance. Who may see a performance, who works on it and who is told all hang on its show, so a performance without any would need a second set of those rules, and a mistake there shows somebody what they shouldn't see. The price is that every list of shows has to leave these out, and there are only two such places. Nobody sees that there is a show behind it: it has one page, one form and one button to archive or delete it. It can't get a second date, because then it is a show.
- **The next one of the same name from a shared calendar is an event again.** Somebody has said once that the choir isn't a show of theirs. It is proposed as a new event each time, and never as another date of the last one.
- It has no map, contacts, equipment or patch of its own. What needs those is a venue.
- A new show starts with the crew, not shared. A new venue starts shared.
- The brief's three states are *planned*, *playing* and *archived*. The last one is the same archive that every record has, so it also has a date and can be undone. An archived show stays in the venue's list and in the search, marked, because old shows are what people look up.
- **Many dates are entered on one page.** What is usual fills the empty fields only when somebody presses the button, so that they see what will be saved and can still empty a field. It isn't stored anywhere. The rows are saved together or not at all, otherwise somebody who corrects a mistake would enter the rest twice.
- That page has no last day, notes or patch. Several evenings in a row are a row each, because each has its own times and people. A performance over several days is entered on its own page.
- **Venues are found by typing,** in the list that the form has anyway. Without JavaScript it is that list. The whole list is in the page, for each row of many dates; with thousands of venues it would have to come from the server.
- A performance can name the version of the patch that was used. The form offers those of its space. Somebody who can't see that patch doesn't see the name either.
- **A performance is an option, confirmed or cancelled.** Everything from before counts as confirmed, and that is what a new one starts as, so nobody has to think about it who doesn't use options. Only the other two are ever said in words.
- **A cancelled performance stays in the lists and the calendar,** crossed out. Somebody who looks for the date should find out what became of it, and the people who were on it are still there if it comes back. It is never the one that the first page begins with, it keeps nobody busy in other calendars, and nobody is told that they were assigned to it. To get rid of it for good, archive it.
- Other calendars get the three as `TENTATIVE`, `CONFIRMED` and `CANCELLED`, and the first and last also as a word in front of the title, because not every program shows them any differently.
- **The first page begins with where the person works,** not with where the crew is next. Only crews with the calendar assign people, so for the others nothing changes. Somebody who works nowhere yet sees the crew's next date and is told that they aren't on it.

## Patches

A patch belongs to a space, and is a venue file of Unbound 512 with all its versions.

- **A stored file is never changed.** The server reads it to check it and to show the heads, and gives back the same bytes, unknown fields included. A file of a newer format is stored, and the page says that it can't show it.
- **Version 2 of the file gives a head a place, and lets it be without an address.** The owner wanted the plot in the venue file, so that the app can choose heads on it. Agreed with the app's side on 30 December 2026:
  - On a head, all optional: `x` and `y` in whole millimetres from the middle of the stage's front edge, to the right as the audience sees it and away from the audience, both or neither, each within a kilometre. `z` in whole millimetres above the stage floor, to a hundred metres, negative in a pit. `bar`, one line of up to 80 characters: what it hangs or stands on.
  - `address` may be left out. The universe goes with it: a head without an address is on none, and one in the file says nothing.
  - Directly in `patch`: `stage` with `width` and `depth` in millimetres, so that the app can draw the outline. Only written when a head has a place, and only into a new version that the editor makes: an uploaded file stays as it is.
  - **A bad place costs the place, not the file,** because at a venue the patch matters more than the plot. A bad address still makes the file damaged, and so does a missing one in version 1.
  - **A file is version 2 only when it needs to be:** a head with a place, a height or a bar, a head without an address, or a stage. Plain patches stay version 1 and open in every app. A version 2 file with fields its writer doesn't know stays version 2.
  - **Both sides keep what they don't know on a head and directly in `patch`,** and nowhere else, so later additions go there. Numbers are written without a decimal point, because the app reads `5000.0` as something else than 5000.
  - **Flown and floor are not in the file.** A boom has a name and stands on the floor, and a lamp on a low riser isn't flown. The file holds the height and the bar, and each side chooses its views.
  - **The app comes first.** Its release of the time knows version 1 only and refuses a newer file, so CUG writes a place only once an app that reads version 2 is out. Until then CUG reads version 2 and writes none of it.
  - **Both sides test against one example,** a made-up file with every kind of head that version 2 has and with fields that neither side knows. It is the app's, under MIT, and lies in the tests here as an unchanged copy (`tests/Support/files/version-2.u512venue`). The tests read it, edit it and upload it. When the app changes its example, take a new copy.
  - **The app refuses a field it doesn't know when it is nested more than 100 deep,** because it has to write it again. CUG has no such rule of its own: it reads what PHP reads, 512 deep, and stores a file as it came. Nothing writes such a file, so the two can differ here.
- **A new patch starts with the crew,** also when it comes from the app. It can be shared like everything else.
- **A new version has to be made from the newest one.** If somebody was faster, nothing is stored, on the site as in the app. Nothing is merged.
- **A file with another `id` is refused as a new version,** because it is nearly always the wrong file. It can become a patch of its own.
- **Two versions are compared by their heads,** which are what a patch is for. The file has no lasting name for a head, so the same one is looked for by its number on the console, then by its name, then by where it is addressed, and each time only what is there once on both sides counts. Groups, notes and what a type's channels do aren't compared.
- **Heads can be edited on the site, and the result is a new version.** Any head can get another name, number, universe and address, because none of these depend on what kind it is. What a type's channels do can't be edited: that comes from fixture files, which aren't here and often may not be passed on. So a new head is one of the app's eight simple types, of a type that the patch already has, or of one named in a GDTF file.
- **The browser sends only what was changed,** and the server puts that into the original file. Everything else stays, also fields it doesn't know. A head that is removed leaves its groups and pan/tilt marks, as in the app.
- **Changes wait on the device until somebody publishes them.** They are kept as they are typed, together with the heads they were made from, so a closed page or a missing connection loses nothing. Nothing is ever published by itself. If somebody was faster, the changes can become a patch of their own, with a new `id`, or be thrown away.
- **New types come out of GDTF files, by name only.** The brief said that the server never fetches GDTF data; the owner has since asked for it, as in Unbound 512. What a file says about its channels belongs to whoever made it, so a type is written the way the app shares it: manufacturer, model, mode and how many channels. The phone adds the rest from its own copy of the file. The app does that when all four agree with a fixture in its current patch, so the names are kept exactly as they are in the file.
- **A GDTF file is read in the browser and never uploaded.** That keeps the rule that the server unpacks nothing, works without a connection, and passes nothing on. The channels are counted as the app counts them.
- **From GDTF Share only the list is fetched, never a file,** because the list has the modes with their number of channels already. Its [rules](https://github.com/mvrdevelopment/tools/blob/main/GDTF_Share_API/GDTF%20Share%20API.md) shaped the rest: everybody signs in with their own account, nobody sees a list that somebody else fetched, it is forgotten after 24 hours, each fixture says who uploaded it, and the window has the credit with the logo. They also want a search to cover a fixture's long name, but the list has only one name.
- **The password for GDTF Share passes through the server and isn't kept there,** neither is the session it opens. A browser can't ask GDTF Share by itself, so the server has to.
- **Whoever wants it saved has it encrypted in their own browser, and only the server has the key.** The owner didn't want to sign in every day. In the database it would be in every backup, and one leak would give away everybody's passwords. This way the browser, the database and a backup are each useless alone. Scripts can't read the cookie, it is sent only to the library's own address, and it is tied to the user. It goes when they sign out, when GDTF Share refuses it, or after 90 days without use. The price: each device is asked once. Somebody who runs the server could still catch a password while it passes through, as with any site one signs in to.
- Heads on the same channels are mentioned before publishing and not refused, because dimmers often share an address on purpose. Channels past 512 are refused for heads that were moved or added.
- Heads with a type that has only a channel count are fine. The app leaves the channels out on purpose when they may not be passed on, and the server doesn't look for them.

## Show files

- **Shows of Linux Show Player can be read on the page of the file:** the cues with their notes, what each does, what to check before the performance, and what changed between two versions. The format is open JSON, so the brief's rule against proprietary show files doesn't apply. The program is GPL-3.0; the names of its fields were read there, none of its code was copied.
- **Nothing in a show is run, played or looked up.** What a command cue would start is shown as text, and mentioned among the things to check.
- **The checks are about what goes wrong quietly:** a target that isn't there, a fade without a time, a follow-up of the last cue or of one that repeats for ever, and recordings outside the show's folder, which don't come along when the folder is copied.
- **Cues are recognised by their id,** so one that was renamed is "changed" and not removed and added. One that was moved is listed once, not everything it passed.
- A show that can't be read is a download like any other file. So is one above 8 MB or 2000 cues.

## The app and the API

[docs/api.md](api.md) is the contract. The reasons:

- **`league/oauth2-server-bundle` for the sign-in.** It is maintained, supports Symfony 7.4 and has the MIT licence. Only the code with PKCE and the refresh token are switched on. The app's client is added by a migration, because it has no secret.
- **Plain controllers, not API Platform.** There are a dozen requests, most of them read-only, and publishing has rules of its own. The OpenAPI document is written by hand, and the tests compare every answer with it.
- **A performance without a venue made two fields of version 1 nullable,** `venue` and `space_id` in the answer about a show. Strictly that loosens a promise. Agreed with the app's side on 1 January 2027, because its app is the only one with access to the API, no version of it asks for shows, and its reader passes over the new field `place`. The other ways were to leave such performances out, which makes a show look shorter than it is, or to put them into a second list that every later app has to join again. What the app does rely on stays: in the answer about a venue every performance has its show's title and its first day.
- **The consent page asks every time.** Any app on a phone can claim the callback address, so an earlier yes proves nothing.
- **Refresh tokens change with every use, with one exception.** If the answer with the new one got lost, the old one works again until the new one has been used. Without that, bad reception would sign phones out. A copied token still shows, because two devices then use tokens from the same place, and that signs the device out.
- **The database has no usable token,** only their numbers. The tokens themselves are signed or encrypted.
- **An access token counts only while its device is connected.** Disconnecting, a new password and switching a user off work at once. Every request costs a look into the database for that.
- **A phone signs in again after 90 days,** because rights from groups are only read then. Shorter is safer, longer is more comfortable; `DEVICE_LIFETIME_DAYS` sets it.
- **The Unbound 512 app is handed out here until it is in a store,** only to people who are signed in. An administrator uploads the APK, because the app has releases of its own. CUG looks at the names inside the file to see that it is an Android app, without unpacking it, and doesn't check the signature: Android refuses an update that is signed differently.
- The page has no logo of the app, because the terms for using it aren't settled.
- **For an iPhone the page only says how.** The app comes through TestFlight by invitation, and nothing of that is CUG's to hand out. The page has no link of Apple's and nobody's address: an invitation is asked for with the form for ideas, which goes to whoever looks after this CUG, and that person sends it or passes the request on. The names of buttons are in English, as the iPhone shows them. It says plainly that nobody has run the app on an iPhone yet, and it asks testers to say whether signing in to CUG, taking a patch and publishing work there.
- The key that signs access tokens is made at the first start and isn't in the backup. After a restore, phones renew their tokens and go on.

## Exchanging venues

Many installations write down the same houses, so venues can go from one to another as a [file](exchange.md). It goes through the app and not through SQL, so that rights, checks and the activity log apply.

- **Everything that is known about a venue's identity is kept.** `VenueOrigin` holds each source and the venue's id there. A venue that is passed on takes all of them along, the first one first, and is recognised by any of them. So the first origin survives a third installation, and nobody has to know the way it took.
- **The same record may exist twice here.** An origin is unique within a venue, not in the whole database. Otherwise a refused import would tell somebody that a crew has the venue privately. The search for similar venues also looks only at what the user can see.
- **Nothing is replaced unless somebody ticks it.** A new venue is added by default, everything else is skipped by default. Within an update, filling a gap is ticked already and replacing isn't.
- **What changed since the preview is asked again.** The import repeats the whole plan inside its transaction, one import at a time, and compares it with what the preview showed. If anything differs, nothing is saved.
- **A general phone number and email address are fields of the venue, not a contact.** A contact is a person, with rights of its own and somebody to ask before it is passed on. A box office is public. The form says so, and that these two are exported.
- **Links are records of their own** with a title and a kind, separate from files: CUG doesn't have the document and can't promise that it is still there. The server never opens one, because an address from a file could point into its own network.
- **Provenance stays with the origin and is shown on the venue's page:** the source's name, how sure it is, its notes and the pages it read. It can't be edited there. When a venue is only linked, none of its data is taken over, so neither is this.
- **No separate credits for now.** The owner decided this on 27 December 2026: the data comes from the houses' own websites and from shows, and little of it from OpenStreetMap. A file that has a field `attribution` can be imported, but the field is ignored. The map keeps its own notice. Look at this again before importing a larger list from OpenStreetMap, because its licence asks for a credit.
- **Imported isn't checked.** *Last checked* stays empty. "Uncertain data" shows on a venue with low confidence until somebody says "Yes, still current".
- **The file is untrusted.** Size, depth and number are limited, everything is checked by type and then by the same rules as a form, and only http and https links are accepted. It waits in the database for its preview, for one user, at most one at a time, and is deleted after the import. One that is left behind goes with the next upload after a day. What [Claude](#claude) hands in waits longer.
- An archived space or piece of equipment isn't brought back by an import. Somebody put it away on purpose.

Known limits: an existing venue can be chosen only when CUG finds it similar, and the API doesn't have the new fields yet.

## Claude

Research about a venue ended up in CUG by copying and pasting. Now Claude can hand it in, over the Model Context Protocol (MCP), at `/mcp`. The code is in `src/Mcp`.

- **Off unless the installation turns it on** (`MCP_ENABLED`). What Claude reads leaves the server, and that is a decision for whoever runs it. Without it the addresses don't exist.
- **Claude hands in, a person decides.** It reads pages that anybody may have written, and some may be written to mislead it. So its one tool that leaves anything behind puts a venue into the preview of the import, and no tool confirms, deletes, publishes, sends or changes. A new tool has to be added to a list in `McpToolsTest` on purpose.
- **The format is that of the exchange file,** and so are the reader, the plan, the preview and the search for similar venues. `VenueSchema` makes the tool's form out of `docs/cug-exchange-1.schema.json`, which is why that file is in the image. The form is stricter than the file: an unknown field is a mistake and not something from a newer CUG, and where the facts come from has to be said. `HandInFile` adds the ids.
- **Claude is a source of its own,** with an id made from this installation's. So a venue's page says what came from it, and the next hand-in for the same venue is recognised. It isn't this CUG's own knowledge, and *Last checked* stays empty.
- **For a venue that is here already, it says which one,** by its id. CUG believes that only for a venue the person may change. Filling gaps is ticked already in the preview, replacing isn't, and nothing is removed because Claude left it out.
- **A hand-in waits for 30 days, and up to 50 wait side by side.** Research goes on while nobody is looking, and several venues may come of one question. An upload by hand is different: somebody sits in front of it, so it stays at one, for a day.
- **No contacts and no files in any answer.** People agreed to be in CUG, not to be sent to a provider of AI.
- **A scope of its own.** A token for `/mcp` doesn't open the API and one of the phone app doesn't open `/mcp`. Each call goes through the same voters and searches as the site, as the person who signed in.
- **Two fixed clients instead of registration.** `claude` is for Claude's own apps and `claude-code` for Claude Code, each with its one callback address and without a secret. Open registration would let anybody put a name of their choice on the consent page. Claude Code listens on a port of its own computer, and the sign-in server compares addresses exactly, so the port is fixed at 8512.
- **The request to sign in has to name this server** (`resource`, RFC 8707). Otherwise another server could send somebody here to sign in and get a token for this one. Claude always names it.
- **`symfony/mcp-bundle` with `mcp/sdk`.** They are made by the Symfony and PHP projects, have the MIT licence and speak both the older protocol with sessions and the one from 2026 without. They are below version 1, so the version is pinned to the minor one, and nothing outside `src/Mcp` knows them. Their check of the host name is off, because the app behind a proxy gets any name that leads to it and every call needs a token; their check of the `Origin` stays.

Later, patches proposed by Claude: they need a state of their own, because a patch has no preview that waits. And the equipment of a house is free text, while a patch needs an exact mode and number of channels.

## Sorting equipment

- **A fixed tree with two levels, and free text beside it.** Sound, light, video and other each have a few kinds, such as fixtures or microphones. Every item has one kind, chosen from a list. What it is more exactly, such as "profiles", is optional text in the same item. With text alone, every keeper named the same things differently.
- **The tree is in the code (`EquipmentKind`), not in the database.** So it is the same in every installation, has a name in every language and survives an [exchange](exchange.md#equipment). A crew can't add a kind of its own; each group has a place for the rest.
- **One kind for each item, no tags.** Then an item is in one place on the page and is counted once.
- **What was written before the tree stays unsorted** until somebody opens it, and stands at the end of the list. A guess from the text would look as if somebody had decided it.

## Equipment as a table

- **CSV, because every spreadsheet writes it and nothing has to be unpacked.** An `.xlsx` file is a zip, and uploads are never unpacked. The page says how to save as CSV.
- **The table looks like the page:** the same names for columns, kinds and conditions, in the reader's language. Both languages are read, whoever wrote the table.
- **It is written for Excel in Slovenian:** semicolons, and UTF-8 with a byte order mark. What is read is more generous: commas, semicolons or tabs, UTF-8, UTF-16 or Windows-1250, whichever makes sense of the headings.
- **An empty cell changes nothing, and a missing row deletes nothing.** Somebody who sends half a table shouldn't lose the other half. What a table can't do is done on the page.
- **Cells that begin like a formula get an apostrophe in front,** because a spreadsheet would run them, and somebody else may have written them. It is taken away again when the table comes back.
- **The preview carries the table along,** so nothing is kept on the server between the two steps. Saving compares again, with the venue locked: if the equipment has changed since the preview, nothing is saved and the preview is shown anew. So a table that is sent twice adds nothing twice.

## Seating plans

- **Rows are typed as text,** `1-15: 1-12 | 13-24`, instead of being clicked together. An auditorium is mostly rows that are alike, so a whole one is a few lines, on a phone too, and works without JavaScript. The text is what is stored, so nothing is lost when it is edited again. [All of it](seating.md).
- **The server draws the preview,** so the rules for the text exist once. The page asks for it while somebody types; nothing is saved by that.
- The sections are one JSON column. They are always read and saved together, and nothing looks for a single seat.
- **Not to scale.** Nobody measures an auditorium seat by seat, and the order of seats is what matters for tickets. Curved rows, tables and standing areas are left out for now.
- **The export is made for [pretix](https://pretix.eu),** which is open source and has a documented form for this. Only its schema was used, and that file is under the Apache License 2.0; no code of pretix is here. A CSV table is for everything else.
- A plan is part of its venue: whoever may change the venue changes it, and whoever sees the venue may download it.
- A plan's count of seats doesn't overwrite the number in the stage details. The page says when they differ, because both can be right: a space can have several plans.
- **In an exchange file a plan stays the text that was typed,** and belongs to its space. Another crew's rows replace ours only as a whole, because half of one numbering and half of another would be no auditorium. The reader counts the seats of the whole file: a line of 20 characters can stand for 10,000 of them, so the size of a file doesn't say how much work it is.

## The plot of a patch

- **A plot is a patch seen from above:** the heads of a venue file on the plan of the space the patch belongs to. So there is nothing to keep beside the file, and a version of the patch is a version of the plot.
- **The stage is the one in the file,** as it was when that version was made, and the one of the space where the file has none. The bars are always those of the space, as they are now: a file names a bar and doesn't measure it.
- **Flown or on the floor says the kind of the bar a head names.** Only where the space has no bar of that name does the height say it, above the stage floor or not, and a head without either is on both views, drawn with a broken outline. The file has no word for it, by agreement with the app's side.
- **The views are chosen without JavaScript,** so the one that is chosen is the one that prints.
- **Heads at the same spot share a mark,** as on a boom, with their numbers side by side and the rest counted. An address is written only for a single head with room around it; the rest is in the list.
- **Bar by bar under the drawing,** in the order of the space's bars and from the left to the right as the audience sees it: the list a crew hangs from. A head that only names its bar is there and not on the drawing. A mark leads to its row.
- **On a phone the drawing keeps a size at which its numbers can be read** and is moved sideways with a finger, like a seating plan.
- Not there: beams, focus, colours, symbols for kinds of fixtures. Full CAD stays out, as decided for rigs.
- **Writing places is behind `PLOT_EDIT_ENABLED`, off at first.** A file with a place is version 2, and an app from before `v0.1.0-beta.3` refuses anything newer than version 1. The agreed order was the app first, and that release came on 1 January 2027. It stays off by default, because a site can't know which app people have: until its owner turns writing on, it only reads version 2. Giving an address to a head that has none, and taking a place away, need no setting: neither makes a file newer.
- **The version of a file is settled after every change,** by the rule agreed with the app's side: version 2 for a place, a height, a bar, a head without an address or a stage, and for a file that was version 2 and carries what this server doesn't know; version 1 for everything else. So a patch whose last place is taken away opens in every app again.
- **The size of the stage goes into the file with the first place and leaves with the last,** taken from the space at that moment. A space nobody measured leaves what the file has.
- **A place is typed in metres and kept in millimetres,** as whole numbers, because the file has no other. Both numbers of a place come together; one alone is refused and not guessed.
- **A measured bar gives what it knows:** its distance from the edge once a head on it has a distance from the centre, and its height when the bar is chosen. A boom or a stand is one spot and gives both numbers. All of it can be typed over.
- **The drawing in the editor is the stage as the space has it now,** which is what the next version gets, with two metres of room at each side and four in front of it: where booms and a bridge are before anybody has entered them. The page of a patch draws the stage of the file.
- **A head that is let go near a bar is on it:** it gets the bar's distance from the edge, its name and its height, and loses name and height again when it is dragged off, unless somebody typed another height. A boom or a stand takes hold as one spot and says nothing about the height, because its heads are one above the other. Only the bars of the view that is shown take hold. Anywhere else a place is kept to 5 cm.
- **The drawing and the fields are two views of the same rows.** Dragging fills the fields in and typing moves the mark, so everything the drawing does can also be done with the keyboard, and a draft on the device needs nothing new.
- **Heads without a place wait in a list under the drawing.** Choosing one and clicking on the drawing puts it there and chooses the next, so a bar is filled with one click for each head. That is also how a plot is drawn before anything is patched: add heads without an address, then place them.
- **Heads at one spot are drawn side by side** in the editor, so that each can be taken hold of; on the page of the patch they share a mark.
- `assets/plot.js` holds where a head belongs and touches no page, so `tests/js/check.mjs` checks it: what it gives goes into the file as it is and has to be whole millimetres.
- Not there: turning a head, zooming, undoing a drag other than with *Razveljavi* in its row. A place that is typed beyond the drawing isn't shown until the patch is published and the page drawn anew.
- **A head without an address has no universe either,** in the editor as in the file. When it gets an address it gets the universe new heads get, which can be changed.

## Bars

- **A bar is anything lights hang or stand on:** a fly bar, a truss, a bridge, a boom, a stand, a place on the floor. The kind says whether what is on it is flown, which a name or a height can't: a boom has a name and stands on the floor.
- **Measured like the places in a venue file,** from the middle of the front edge of the stage, to the right as the audience sees it and away from the audience, in whole millimetres. So a bar and a head on it need no conversion, and a bar in front of the edge, above the audience, simply has a negative distance. People type metres.
- **Everything but the name may be missing.** A house often knows the names of its bars long before anybody measures them, and a head of a patch only needs the name.
- **A name is there once in a space,** whatever its capitals and spaces, because a head of a patch says which bar it is on by the name.
- The bars are one JSON column of their space, like the sections of a seating plan: always read and saved together. They are kept in the order of a walk from the audience to the back wall.
- **The stage plan is drawn from the middle of the front edge,** and so is its grid of metres. It also draws where nobody measured the stage: bars around the edge they are measured from.
- **A bar runs across the stage unless it is turned.** Its rotation is in whole degrees, from -90 to 90: nothing or 0 is across the stage, 90 is along it, as a truss by a side wall or the sides of a truss box, and anything between is a bar that hangs at an angle. The owner asked for this on 30 December 2026: until then only bars across the stage could be written down. A positive rotation takes the end at the audience's right towards the back wall. -90 is the same line as 90 and is kept as 90, and 0 is kept as nothing, so that one bar is written in one way.
- **The distance and the offset of a turned bar say where its middle is,** as they do for every other bar. Two ends would say the same, but then a bar across the stage would need four numbers where it has one. A bar that is turned and has no length runs as far as the stage is deep.
- **Booms and stands are one spot,** so a rotation says nothing about them and is not kept.
- **On a turned bar a head keeps to the bar's own line.** Across or along the stage its place stays on the 5 cm steps of the stage, so the numbers stay round. At an angle the steps are counted along the bar from its middle, and the two lengths of the place are then whatever that comes to in whole millimetres. The list of a bar that is turned goes along the bar from the audience to the back wall, and says for each head how far from the edge it is.
- **The page for the bars draws what is typed,** because a distance, an offset and a rotation are three numbers that say little until they are seen. The owner asked for it on 30 December 2026. The server draws it, a moment after the last key, as it does for a seating plan: there is one way of drawing a bar, and a second one in the browser would have to agree with it for ever. It saves nothing, and without a connection the last drawing stays. Half of a row is drawn: a bar without a name yet is there, and one with a number that can't be is left out. The bar of the row somebody is in is found by its name and stands out.
- **Many of a kind at once,** because a fly system is thirty bars that differ by a number and 20 cm. That needs JavaScript; without it the page has three empty rows, and saving brings three more.
- **In an exchange file the bars of a space are taken as a whole,** like the rows of a seating plan: half of one house's measuring and half of another's would be no rig.
- The free text about rigging stays, for what no table says: how the bars move, who may move them.

## The sheet to print

- **It is a web page with print styles, not a PDF made on the server.** Every browser can save it as a PDF, and a PDF library would be one more dependency to keep safe.
- **Shows aren't on a venue's sheet,** because paper is passed on and shows are what crews keep to themselves. Contacts can be left out, and the page reminds people that they are personal data.
- **A performance has a sheet of its own,** which is the same page with the day in front: the show, the times, who works, the notes and what went wrong there the last time. It is for the crew that goes there, so it does name the show. Who works is on it only for that crew, as on the page of the performance, and whoever can't come isn't. The house's equipment is one tick away, because the crew mostly brings its own. One controller writes both, so that what a venue's sheet may show is decided in one place.

## Feedback instead of approval

Anyone who sees a venue can say "Yes, still current" or describe what is different. The first updates the venue's *last checked* date. The second stays on the page for its keeper, who marks it done or dismisses it. Feedback never changes the details by itself, and nothing waits for approval. A confirmation counts for everybody, for 6 months, so that the same venue isn't confirmed again at every visit. The date stays visible all the time, and so does the link to report a change. A keeper who settles a report confirms the venue too. An import from a source that isn't sure asks again at once.

## On the phone

- **The site itself is the app.** It is one interface to maintain, and there is no app store in between. Unbound 512 is another matter: it needs patches without a network and uses the [API](api.md).
- **Installing it is offered once,** on phones and tablets only, as the owner asked. Any answer counts for good on that device, also after signing out. Browsers on Android give the site a button for it; on an iPhone only words are possible.
- It opens with the page for today: where the crew goes next, and right after that what is near. The nearest venue is worked out in the browser, as on the map.
- Whoever writes a venue down has confirmed it, so it isn't asked about for the next six months. An imported one is: nobody here has seen it.
- The question isn't asked on that first page, only announced there: to answer it, one has to see the details.
- "You seem to be here" allows for 300 metres and for what the phone says about its own error, up to 700 metres more. Coordinates are often those of a street or a town.
- **Pages that somebody opens stay on the phone for 30 days, contacts included.** The owner wanted that: a stage often has no signal. It is on from the start in the installed app and off in a browser, which may be somebody else's. The next show and its venue are kept without being opened, and a venue has a button that keeps everything about it.
- The network always comes first. A kept page counts only when the server doesn't answer within four seconds, and says how old it is. A phone on a lighting network has Wi-Fi and no internet, and would otherwise wait for minutes.
- **What is kept goes when somebody signs out, or when somebody else signs in.** Before that it asks if photos are waiting. A page that is deleted, or that they may no longer see, goes the next time it is asked for. A lost phone can't be emptied from afar: a new password signs it out, but what it has kept stays for up to 30 days, behind the phone's own lock.
- Audio and show files are never kept by themselves; plans and other files that the browser can show are, up to 25 MB each.
- **A photo taken in CUG waits on the phone until it has arrived.** The phone's camera hands it over without putting it in the gallery, so a lost connection would lose it. The button opens the phone's own camera, which needs no permission from the site.
- What another app shares goes to a list on the phone, where somebody says which venue or show it belongs to. The server sees nothing before that.
- The page for "no connection" is the same for everybody. A new version, language or theme fetches it again.
- Signing in lasts as long as anywhere else, see [Signing in](#signing-in).

## Framework and packages

- **Symfony 7.4 LTS, not 8.** Bug fixes until November 2028 and security fixes until November 2029, while 8.2 ends in July 2027. A small self-hosted app shouldn't need a new major version twice a year.
- **`drenso/symfony-oidc-bundle` for OpenID Connect.** Symfony 7.4 can check tokens but doesn't have the sign-in itself; 8.2 does, which is worth a look at the next LTS. Two checks were added in front of the bundle's own: the ID token must have an expiry and a subject and be meant for this client (`CompleteIdToken`), and the discovery document must belong to the configured issuer (`DiscoveryGuard`).
- **FrankenPHP, in its ordinary one-request-at-a-time mode.** One container with the web server and PHP together, so there is no second service and no shared volume for assets, and an upload goes straight to PHP. Worker mode would be faster, but then state can leak from one request to the next.
- **More PHP threads are started while requests wait** (`max_threads auto`), because an upload or download keeps one for as long as it takes. Measured with two threads and four slow uploads: a page didn't answer in 12 seconds. With threads allowed to grow and six slow uploads it took 0.05 to 0.2 seconds. The limit follows from the memory and `memory_limit`, which is high for the sake of large photos, so a small server can set a number. The two threads for each processor at the start are counted by `docker/entrypoint.sh`, because FrankenPHP begins with a single one as soon as it may add more. The first server that ran this showed it.
- The image reads the framework's classes once when it starts (`opcache.preload`) and doesn't look whether files have changed. Measured on the sign-in page of one machine: 6.2 ms instead of 7.2. That is what can be had without worker mode.
- **PostgreSQL 18** with its own `unaccent`, so a search for "skofja" finds "Škofja". No separate search service.
- **The search looks for every word anywhere in a record,** as a part of a word and without an index. That reads every row, which is nothing for some hundreds of venues. An index for it (`pg_trgm`) or whole-word search with stemming would be the next step, and Slovenian has no stemmer in PostgreSQL.
- **A contact is also found by what they are somewhere, and by the name of that place,** but only at venues and shows that the person searching sees. Otherwise a role would say that a hidden venue exists. A file is found only where its venue and show are seen, which is the rule of its own page.
- **Performances are found by what was written about them, never by their show or venue alone.** Those have results of their own, and every date of a show would bury them. The show and the venue only narrow it: "dimer avditorij". They are on the page of results, not under the field while somebody types.
- **Why a result is there is worked out after it was found,** by looking for the same word again in the fields that the row doesn't show. The database decides what is found. If the two disagree about a letter, the result has no excerpt and nothing else changes.
- **Sorting the list of venues by distance stays on the map,** which already does it in the browser. A list that the server sorts would need the person's location there, and it is deliberately never sent.
- **The JavaScript libraries are in the repository,** unlike those of PHP. They used to come from jsDelivr with every image and every run of the checks, and it twice refused and held up a release. They are 700 KB, and a new version shows up as an ordinary change. The files are the ones that jsDelivr bundles, because the framework's own commands fetch them from there.
- `scripts/check-licences.php` stops the checks when a dependency has a licence that isn't on its list.
- **The JavaScript has a check and still no build.** Node is in the development image only, and reads each script as a module, which finds a slip before a phone does. `assets/gdtf.js` is tested, because a wrong count of channels puts every head after it on a wrong address. It reads XML with the browser's parser; the tests give it a small one of their own, so they cover the counting and not how a browser reads a damaged file. What the controllers do on a page isn't tested.

## Signing in

- Somebody who signs in through the provider is known by issuer and subject. An email address never joins two accounts. It is unique only among accounts with a local password.
- Rights from groups are set at every sign-in. A crew membership that an administrator gave by hand stays, unless the groups name the same crew.
- `OIDC_ROLE_MAP` names crews, because a right belongs to a crew. `admin` alone means the whole site, `admin@crew` leads one crew. The brief's three groups fit one crew; more crews need more groups.
- Sessions end 12 hours after sign-in (`SESSION_LIFETIME`), also while in use. This limits how long somebody keeps a right after leaving a group. A new password ends that user's other sessions.
- **Whoever ticks "Remember me on this device" stays signed in for 30 days after their last visit.** It is meant for the installed app, where the tick is there from the start. The cookie is signed with the password's hash, so a new password signs out every phone, also a lost one, and nothing has to be stored for it. A session still ends after 12 hours, but the next one begins by itself and keeps what was being typed. The administrators' view ends with the session as before.
- **Accounts linked to the identity provider are remembered only where `OIDC_SCOPES` names `offline_access`,** and then with the provider's own refresh token: their rights come from groups, and a cookie of ours alone couldn't read those again. Each time a session ends, the provider is asked. It answers with the groups as they are now, or refuses, and then the person is out. Without the scope everything is as before: signing in again after 12 hours, which is one tap while the provider still knows them.
- **The refresh token is kept in a cookie on the device and nowhere on the server.** It is encrypted with a key made from `APP_SECRET`, names the account and ends after 30 days. A copy of the database holds nothing that signs anybody in, and signing out of a device needs no bookkeeping. The price: a phone that was lost can't be signed out from here. Disable the person or end their sessions at the provider, and the next renewal refuses.
- **A provider that doesn't answer puts nobody out for a day.** They keep the rights that they had, and the provider is asked again every five minutes. That it refuses and that it can't be reached are told apart; the library says the second only in the words of its message, so `RenewalTest` holds it to them.
- **The provider gives a new refresh token each time and takes the old one back,** so two tabs that come back at once would sign each other out. The first one asks, and for a minute the others get its answer.
- **The tick chooses between two links; it is not a form.** The site lets a form lead only back to itself (`form-action 'self'`), and Chrome and its relatives also check where the answer to a form leads. The sign-in with the tick was a form at first, and its answer leads to the provider: in those browsers the button did nothing, without a word on the page. It was found on 30 December 2026, when somebody couldn't sign in at the owner's testing version, the only one with the tick; Firefox doesn't check the answer, so it had passed there. A link is not held to that rule, and it is what the sign-in without the tick always was. The stylesheet shows the link that fits the tick, with `:has()`; a browser that doesn't know that gets the plain link and no tick. No test here runs a browser's own rules, so `StaySignedInTest` only holds the page to having no form that leads to the provider.
- **An offline token doesn't make the site work without a connection.** Pages that the phone kept are read from the phone, without asking who is there. Whatever goes to the server still needs the server.
- **A forgotten password is a link by mail, not a question about the old one.** It is the one-time link from the console, sent to the address of the account, so it gives nothing to anybody who couldn't already read that person's mail. The page says the same to everybody, an address gets three an hour, and the link is written with the site's own address, not the one the request named. Whoever comes in by it chooses a password without the old one for half an hour. Accounts of the provider get none: their password is there.
- **The old address hears when an account gets a new one,** because that is the first thing somebody does with an account that isn't theirs.
- The way in when the provider is down is a one-time link from the console, not a permanent emergency account.
- **A new email address takes the password.** Whoever finds a phone unlocked could otherwise have a sign-in link sent to an address of their own.
- **Signing out takes a token,** although the cookies already keep other sites from doing it: a page on a neighbouring address under the same domain could, and signing out also empties what the phone keeps. A button with an old token leads back to the profile and not to an error, so nobody walks away thinking they are out.
- **The address for signing out, opened as a page, leads to that button too.** People write `/logout` by hand, and the owner's log showed it on 30 December 2026 as a refused request with an error page. It still signs nobody out, for the reason above: a link is enough to send somebody on a visit. Whoever is signed out already gets the sign-in page.

## Rigs

- **MVR files are shown on the page of the file:** flat views from above and from the front, a view to turn, a table of the fixtures, and a comparison with a patch. An MVR is a ZIP with XML and models from anyone, so the owner agreed to this exception from "never unpack" only if it is properly sandboxed.
- **A process of its own opens the archive, and the kernel locks it in.** `bin/read-mvr.php` runs with Landlock, so it can read its own program, PHP and this one file and write nothing; with a system call filter that refuses every socket; without the site's environment variables; and with limits on time and memory. A test runs other code in the same lock and checks that it reaches nothing. `setpriv` from util-linux does it, so there is no new package.
- **It fails closed.** Landlock needs a recent Linux kernel on the server. Without it, a rig isn't shown, the file stays a download and a warning is logged. Opening the archive without the lock is not an option to switch on.
- Inside the lock nothing is written, not even under another name: entries are unpacked into memory, up to a limit that doesn't trust the size the archive claims. Names in it are only compared, never used as paths. A document type in the XML is refused, so there are no entities.
- **What comes out is only numbers and short texts,** which are checked again and kept for 30 days under the file's hash.
- **Models are drawn as boxes.** That needs only the outer dimensions, which glTF files state and the older 3DS files give through their corners. It shows where the stage, the trusses and the drapes are, it stays fast on a phone, and it needs no 3D library. Models may also have rights of their own; nothing of them is passed on.
- **GDTF files inside an MVR stay closed.** The name of the type and its mode are in the scene already.
- **The audience is on the negative side of the depth.** The specification doesn't say, but the examples that were tried agree.
- **A rig and a patch are compared by address first,** because that is where a light answers. What is left is found by its number, and then its address differs. The patches offered are those of the venue, or of all venues where the show plays, and only what the user may see.

## Files

- Stored files are never changed or overwritten; a new upload is a new version. Two people uploading at once get two versions.
- The browser shows only images and PDFs whose content was verified, not just their name. Everything else, SVG and HTML included, is a download.
- Thumbnails are new WebP images without any metadata. The original keeps its metadata, and the page says so.
- **Looking through photos uses a copy of at most 1920 pixels,** a WebP like the thumbnail and without metadata either. It is made with the thumbnail, or the first time somebody looks at an older photo, and is not in the backup.
- **HEIC photos open as a JPEG copy.** iPhones save photos as HEIC, and most browsers can't show that. The download is the unchanged original. The copy lies beside the thumbnail, is not in the backup and is made again when it is missing. Like the original, it keeps what the camera noted, including the place.
- **`heif-dec` of libheif reads them, from the Debian package `libheif-examples`** (the program MIT, the libraries LGPL). PHP's gd can't. It runs as a process of its own, without the site's environment variables and with limits on time and memory, because such decoders have had security holes. Security fixes come with a new image. HEVC, the compression inside, is covered by patents in some countries. That is no matter of the licence, but whoever offers CUG commercially should know it.
- An empty file is refused, because it is nearly always a failed export.
- **Uploads are never unpacked, with one exception:** MVR files, see [Rigs](#rigs).

## Database

Rules that must never break are also in the database: a file has exactly one place, visibility and crew fit together, a venue with an owner is shared, coordinates come in pairs, version numbers don't repeat, a performance doesn't end before it starts.

Deleting a venue for good takes its performances and their files with it, also those of other crews; the shows stay. The page that asks for confirmation says how many there are, but not whose. Deleting a show does the same the other way round.

Venues, spaces, equipment, shows, performances and files are archived. Users are switched off and crews stay. The last space of a venue can't be removed.

## Status

*Administration, Stanje* shows what whoever looks after the server would otherwise learn only when something is missing: the regular tasks, the last backup, room on the disk, shared calendars that fail, mail and sign-in. It reads everything when it is opened and stores nothing. Red is for what is wrong now: tasks that stopped, a backup older than eight days, a disk without room for two of the largest files. No backup at all is said without red, because the site only knows of those that `scripts/backup.sh` made. Calendars are named with their crew, which a site administrator may see anyway, and never with their address.

## Logs and activity

The app logs warnings and errors only, and there is no access log, because addresses contain search terms and those can be names. The activity log has who, when, what kind of record and which fields, but never the values. It names a record only if everyone can see it, and never names a contact or somebody who was invited.

## Backup

The database is saved first and the files second. Files never change, so one that arrives in between is only extra. One that is deleted in between is noticed and the backup fails.

- **Nothing is removed unless somebody asks,** with `--keep`. Then only finished backups with the script's own names go, and only after the new one is checked.
- **Every backup is a whole copy.** Files never change once stored, so a tool that keeps each only once (restic, Borg) on the folder of backups saves the room. The script stays something that can be read in a minute.
- **`scripts/check-backup.sh` restores a backup for real,** in an installation of its own that reads no `.env`. It uses the site through its pages to put a file in, so that it also notices when a page stops working. It doesn't cover a new table with stored files: `backup.sh` names those tables, and so must whoever adds one.
- **The site knows when the last backup was made** from a file that the script touches, as with the regular tasks. It can't see the folder of backups, and shouldn't.

## Releases

A version tag builds the image and moves `latest`, `rc`, `beta` or `dev`. Two rules go with it:

- The checks run before the image is published.
- **A beta is tried on a testing version before it is released.** Until the first release everything was changing, and the owner's real installation followed `beta` like the testing one. On 30 December 2026 the owner asked for the real one to follow releases and for betas to go to the testing version first: to see that a version is published, starts and updates the tables, and to use a bigger change there for a while. [How it goes](releasing.md#try-a-version-on-a-testing-version-first).
- **The first release is 1.0.0, though its betas were numbered 0.1.0.** The owner chose the number on 30 December 2026, content with the shape the app had taken. The changelog says that the versions follow Semantic Versioning, so from here on a change that breaks the [API](api.md), the [exchange of venues](exchange.md) or the settings of an installation would need a new first number.
- **The container updates the tables when it starts.** The brief wanted a separate command. The owner changed this on 27 December 2026, after a server ran a new version on old tables and every page failed.

How that update behaves:

- **All or nothing.** All steps run in one transaction. After a failure the previous version still works, without restoring anything. So a step that PostgreSQL can't run in a transaction, such as `CREATE INDEX CONCURRENTLY`, isn't possible.
- **A failure doesn't stop the container.** The site starts and shows a notice instead of its pages, and the health check fails, so `docker compose up --wait` reports it. A container that restarts over and over would only show the proxy's error.
- **Only the start of the site does it,** not single commands such as those of a backup or a restore. When two containers start together, one waits for the other.
- **There is no backup before it.** The app can't make one of the whole installation. The README asks for it before an update.
- **The log gets the first line of an error only.** The next ones can hold the values of a row, and those can be contact details.

## Languages

An app gets its texts in the language it asks for. The rest is about the site.

**Slovenian first.** The site starts in Slovenian, also in a browser that is set to English, because many people here have theirs that way. Everybody can switch at the bottom of any page, and the choice is remembered. `DEFAULT_LOCALE` changes the start for a whole installation. Names that the app gives by itself, such as that of the first space, are Slovenian, and so are the texts in the tests.

**Dates are written as 27. 12. 2026 and times as 14:30, in both languages.** The owner wants it so. The two formats are in `DateFormat`. The browser's own fields for a day and a time follow the browser's language, so an English browser asks for the month first and for AM or PM. The forms therefore have text fields, which also take 27.12.2026 and 1430, and the browser only lends its calendar. A date with slashes is refused, because 3/4 can be a day in March or in April. The API, calendar links and exported files keep the formats that computers expect.

Both languages are complete, including administration. What only an operator or a developer reads is in English: console commands, logs, code and documentation. Texts are whole sentences with ICU plurals, because Slovenian has a dual and changes word endings. Slovenian is the original: a test fails when another language misses a text or a placeholder.
