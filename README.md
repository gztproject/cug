<img src="assets/images/icon.svg" width="96" alt="">

# CUG

*Vse visi na cugu.*

Where theatre and lighting crews keep what they know about venues and the shows they did there: the stage, power and rigging, the people to call, the equipment, plans, photos and lighting patches, and for each show where it played and what went wrong. Self-hosted, on a phone or a desktop. It starts in Slovenian, and everybody can switch to English.

A *cug* is what Slovenian stage crews call a fly bar.

Everybody has to sign in; nothing is public. Each venue, show, patch, contact and file is visible to everyone who is signed in, to one crew, or only to the person who made it.

Patches are the venue files of Unbound 512, an app for lighting over DMX. You can upload and download them on the site, and change their heads there. The app will be able to do that by itself, through the [API](docs/api.md); its side isn't written yet, see [HANDOFF.md](HANDOFF.md).

- [Install](#install)
- [Behind your HTTPS proxy](#behind-your-https-proxy)
- [Users and crews](#users-and-crews)
- [A testing version](#a-testing-version)
- [Calendar](#calendar)
- [Shared calendars](#shared-calendars)
- [Mail](#mail)
- [Sending a show or venue by email](#sending-a-show-or-venue-by-email)
- [Maps](#maps)
- [Single sign-on with Authentik](#single-sign-on-with-authentik)
- [When nobody can sign in](#when-nobody-can-sign-in)
- [Phones](#phones)
- [Notifications](#notifications)
- [Claude](#claude)
- [Update](#update)
- [Backup and restore](#backup-and-restore)
- [Development](#development)

## Install

You need Docker with the Compose plugin.

1. Get the code.

   ```bash
   git clone https://github.com/gztproject/cug.git
   cd cug
   ```

2. Make the settings file and put two long random values in it, one for `APP_SECRET` and one for `POSTGRES_PASSWORD`. Make each with `openssl rand -hex 32`. Set `DEFAULT_URI` to the address people will use.

   ```bash
   cp .env.example .env
   chmod 600 .env
   ```

3. Build and start it. To run a published image instead, set `CUG_IMAGE` first, see [docs/releasing.md](docs/releasing.md).

   ```bash
   docker compose up --build --detach --wait
   ```

   It makes its tables by itself when it starts.

4. Create the first administrator. It asks for the address, name, password and the name of your crew.

   ```bash
   docker compose exec app php bin/console app:user:create-admin
   ```

The site now answers on `http://127.0.0.1:8080`. All other settings are explained in [.env.example](.env.example); after changing one, run `docker compose up --detach`.

To show 3D rigs from MVR files, the server needs a recent Linux kernel with Landlock. `cat /sys/kernel/security/lsm` has to name `landlock`. Without it everything else works, and the files are downloads only.

Two volumes hold everything: `database` and `files`. The app runs as an ordinary user without any privileges.

## A testing version

If you run one installation for trying things out and another for real work, set this in the `.env` of the first and run `docker compose up --detach`:

```
TEST_SITE=true
REAL_SITE_URL=https://cug.example.org
```

Every page, also the one for signing in, then begins with a big banner: this is a testing version, everything in it may be deleted. `REAL_SITE_URL` adds a link to the real one. `TEST_SITE_TEXT` replaces the explanation with your own words, the same in both languages. On a phone's home screen the app is called *CUG test*, so that nobody mixes the two up.

To give it the content of the real one, see [A second installation with the same content](#a-second-installation-with-the-same-content).

It is also the place to try a new version before the real installation gets it: let it follow the `beta` channel and the real one `latest`, see [docs/releasing.md](docs/releasing.md#try-a-version-on-a-testing-version-first).

## Behind your HTTPS proxy

CUG doesn't do HTTPS itself. The proxy has to pass on the address and the protocol, or links and cookies come out wrong. It also needs a body limit at least 16 MB above `MAX_UPLOAD_MB`, because the form around the file takes some room.

nginx:

```nginx
server {
    listen 443 ssl;
    server_name cug.example.org;
    # ssl_certificate ...

    client_max_body_size 520m;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-Host $http_host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        # Passes large files straight on instead of storing them first.
        proxy_request_buffering off;
        proxy_read_timeout 300s;
    }
}
```

Caddy sets the headers itself and has no body limit:

```
cug.example.org {
    reverse_proxy 127.0.0.1:8080
}
```

In other proxies, look for a limit on how long a whole request may take. An upload over venue Wi-Fi can last many minutes. In Traefik that is `respondingTimeouts.readTimeout`, 60 seconds by default.

**Which proxies are trusted.** `TRUSTED_PROXIES` is `private_ranges` by default: whoever connects from a private address may say who the visitor is. That fits a proxy on the same machine or network. If the port can be reached by others on that network, list the proxy's address instead.

**Upload size.** `MAX_UPLOAD_MB` sets the limit for the app and PHP together. Uploads have no time limit in the app; making a page has 60 seconds.

**Many people at once.** Every upload and download keeps one PHP thread busy for as long as it takes. The server starts two threads for each processor, and more while requests wait, as far as the memory allows. On a server with little memory, `PHP_MAX_THREADS` in `.env` sets how many there may be at most, and `PHP_THREADS` how many there are from the start.

**Logs.** CUG doesn't log addresses, but proxies usually do. Two kinds hold a secret: `/invitation/…` and `/calendar/feed/…`. Whoever reads the proxy's log could use them, so keep it as private as the site, or leave these two out.

**HSTS.** Set `Strict-Transport-Security` in the proxy if you want it.

## Users and crews

| | |
|---|---|
| **Viewer** in a crew | Sees what the crew has. Can keep private records and answer "Is this still current?" |
| **Editor** in a crew | Also adds and changes the crew's venues, shows, patches, contacts, equipment and files, and can delete its contacts |
| **Leads** a crew | Also invites people, sets their rights, renames the crew, claims venues for it, turns on its calendar and says who works |
| **Site administrator** | Looks after all users and crews, confirms who owns a venue, and deletes permanently. Doesn't see other crews' private records |

Everybody is in at least one crew. Somebody who is in none can only open their account page. One person can be in several crews with a different right in each. [docs/decisions.md](docs/decisions.md#who-may-do-what) has the exact rules.

**Adding people.** Everybody comes in by invitation, or through [single sign-on](#single-sign-on-with-authentik), which needs none. Whoever leads a crew opens it from the account page and chooses *Povabi v ekipo* (Invite to the crew). A site administrator can invite to any crew: *Administration, Users*, *Povabi uporabnika* (Invite a user). The person gets a letter with a link, chooses a password or signs in, and is in. The link works once, for 14 days. It is also shown on the page, so an invitation works without mail.

**The administrator view.** A site administrator sees the site like anybody else. All crews, the claims for venues, and Administration open after switching on the administrator view on the account page. A bar at the top shows that it is on, and turns it off again.

**Venues with an owner.** A house that uses CUG can have its own crew. Whoever leads it opens the venue and chooses *To je naše prizorišče* (This is our venue). After a site administrator confirms it, only that crew changes the venue's details, and everybody still sees them. Shows, patches, contacts and files of other crews stay theirs.

**Another site administrator.** Invite the person first. When they have come in, open them in *Administration, Users* and tick *Skrbnik sistema* (Site administrator).

Users are switched off, not deleted, so that it stays clear who wrote what. Contacts can be deleted completely.

## Calendar

A module that each crew turns on for itself. Until then, nothing on the site mentions it.

**Turn it on.** Whoever leads the crew opens it from the account page, chooses *Uredi* (Edit) and ticks *Ekipa uporablja koledar* (The crew uses the calendar). *Koledar* (Calendar) then appears in the menu of everybody in the crew.

**Fill it.** What is in it are the performances of the crew's shows, past and future. With the calendar on, a performance also has times: crew call, start and end.

**A list of dates at once.** On the show's page choose *Dodaj več datumov* (Add several dates). Type the days one below the other, `14. 3.` is enough, and only what is out of the ordinary. Then enter the usual venue, times and people at the top and press *Izpolni prazna polja* (Fill the empty fields). Nothing is saved until *Dodaj vse* (Add all), and then all of it or, if there is a mistake somewhere, none.

**Somewhere that isn't a venue.** For a garden, a square or a stage that stands for one evening, open *Brez prizorišča, samo za enkrat* (Without a venue, just this once) on the performance's form, and write where it is and the address. It works like any other performance, and nothing is added to the venues. Everyone who sees the show sees the place. Among several dates, type the place in the column for the venue and choose *samo za enkrat* (just this once) at the end of the list.

**Something that isn't your show.** For what others do in your house, such as a visiting concert, choose *Dodaj dogodek* (Add an event) in the calendar. It needs only a name, a place and a day. Its page takes riders and other files, contacts and the people who work on it, like that of a performance. It is on the calendar and at the venue, but not among the shows.

**Say who works.** Whoever leads the crew right-clicks a performance in the calendar, or clicks the names in it, and ticks people. Each tick is saved at once. *Razporedi ljudi* (Assign people) on the performance's page does the same and also has a task for each. Only members of the crew see who works, also when the show itself is shared with everyone.

**They answer.** Whoever is ticked is asked whether they can come, and answers on the first page or on the performance: *Pridem* (I'm coming) or *Ne morem* (I can't), with a reason if they like. Until then the calendar says *čaka* (waiting) beside their name. Whoever leads the crew reads on the first page who hasn't answered and who can't come, can enter an answer after a phone call, in the same menu or on the performance's page, and can ask again. Moving a performance to another day asks everybody again.

**People without an account.** On the crew's page, *Dodaj osebo brez računa* (Add somebody without an account) makes a contact that can be ticked like a member. Nothing is sent to them, so whoever leads the crew enters their answer. When they get an account later, invite them from that contact, or let them press *To sem jaz* (That's me) on their first page: what was entered for them is then theirs.

**Set `APP_TIMEZONE`,** for example to `Europe/Ljubljana`. Times are entered in that time zone, and other calendars get them converted from it. Without it, they are taken as UTC and end up an hour or two off. The calendar page says which one is used.

**See it in another calendar.** *Povezave za druge koledarje* (Links for other calendars), below the month, makes a link: one for what you are assigned to, and one for everything in each crew.

| | |
|---|---|
| Nextcloud | In Calendar, add a new subscription from a link. It asks for changes every hour. If both servers are on the same local network, Nextcloud refuses at first; its administrator allows it with `occ config:app:set dav webcalAllowLocalAccess --value yes` |
| Google | On a computer: *Other calendars*, *Add*, *From URL*. The phone app can't add one, but shows it afterwards. Google decides when it reads the link again, often after several hours. It has to reach your site from the internet |
| Others | Whatever they call a subscription to an iCalendar or `.ics` address |

**The link is the key.** Other calendars can't sign in, so whoever has the link can read it. It gives titles, venues with their addresses, times and your own task, and never who else works, notes, problems or contacts. It is shown once. *Zamenjaj* (Replace) makes a new one and ends the old. A link also shows nothing any more once its owner leaves the crew or is switched off, or the crew turns the calendar off.

## Shared calendars

Whoever leads a crew often gets the dates in a calendar that somebody else keeps, one for each show or one for all the crew's work. CUG reads both kinds. **Nothing gets into the crew's calendar by itself:** every event first waits under *Za pregled* (To review).

**Add one.** In *Koledar* choose *Za pregled*, then *Deljeni koledarji* (Shared calendars), and paste the address of its iCal file:

| | |
|---|---|
| Google | On a computer, open the calendar's settings, *Integrate calendar*, and copy the *Secret address in iCal format*. [Only the owner of the calendar sees it](https://support.google.com/calendar/answer/37648), so with a calendar that was shared with you, ask them to send it. The ordinary link for sharing works only for public calendars |
| Nextcloud | Make a public link to the calendar and paste it as it is |
| iCloud | Turn on *Public Calendar* and copy the link |
| Others | Any address of an iCalendar or `.ics` file, `https://` or `webcal://`, that opens without signing in |

Then say whether it is the calendar of one show or of the crew's work, and whether events begin when the show starts or when the crew has to be there.

**What CUG makes of an event.** In the calendar of a show, every event is a performance of it. In one of the crew's work, the show is looked for in the title. The venue is looked for in the place and the title, by name and town. If there is only a town, its only venue is proposed, or you choose among several. What isn't known yet can be added with the same click, and is marked as new.

**Review it.** *Potrdi* (Confirm) puts the performance into the crew's calendar, *Uredi in potrdi* (Edit and confirm) lets you change it first, keep the place for that date only, without adding a venue, or confirm it as a one-off event that isn't a show, and *Zavrni* (Reject) puts it away; it can be taken back. Those whose show and venue are both known can be confirmed together.

**Later changes** wait for review as well. If the time or place of a confirmed event changes, or it disappears, CUG says what is different and you decide. It never changes or removes a performance by itself.

Only whoever leads the crew sees all this. Calendars are read every 15 minutes, up to 18 months ahead, and CUG never writes into them. The address is stored encrypted and isn't shown again; if you change `APP_SECRET`, enter the addresses anew. A calendar on a server in your own network is refused unless you set `CALENDARS_ON_LOCAL_NETWORK=true`.

## Mail

CUG sends these letters: invitations, shows and venues that people [send to somebody outside](#sending-a-show-or-venue-by-email), ideas that people write from the foot of each page, what people chose to be [told by email](#notifications) about their work, a link for whoever [forgot their password](#when-nobody-can-sign-in), and a word to the old address when somebody changes the address of their account. Set `MAILER_DSN`, `MAIL_FROM` and `IDEAS_TO` in `.env` and run `docker compose up --detach`. In the user name and password, write special characters as `%XX`: `@` is `%40`, `#` is `%23`, `/` is `%2F` and `$` is `%24`.

Then send yourself a test: switch on the administrator view and choose *Administration*, *Preizkus pošte* (Test email). If the mail server refuses the letter, the page shows its answer, says what to check, and has the whole conversation with the server without the password. A letter that was taken can still end up as spam or come back later. The page can't know that.

Without these settings nothing is lost. The link of an invitation is shown on the crew's page, ideas are kept in Administration, the page for sending a show or venue says that mail isn't set up, news about work comes as notifications only, and a forgotten password takes the link from the console.

**Staying out of the spam folder** depends mostly on the domain in `MAIL_FROM` and the server that sends for it:

- **Send through the mail server of that domain,** with a user name and password, not straight from the machine that CUG runs on.
- **SPF:** the domain's DNS lists that server as one that may send for it.
- **DKIM:** that server signs the letters, and the public key is in the DNS.
- **DMARC:** a `_dmarc` record in the DNS says what to do with letters that fail. `v=DMARC1; p=none` is enough to begin with.
- **`MAIL_FROM` is an address that exists,** at the same domain that SPF and DKIM are for. An address at Gmail or another provider doesn't work here unless you send through that provider.

To check it, send the test to an account at Gmail or Outlook and look at the original of the letter: SPF, DKIM and DMARC should all say *pass*. No setting can promise the inbox, so ask the first few people whether the letter came.

The letters themselves are plain text. An invitation has one link, greets the person by name, says who invites them, and can hold a personal note. A reply goes to whoever sent it, so that person's address is in the letter.

## Sending a show or venue by email

For people without an account: a show's rider for the venue, or what is known about a venue for a colleague from outside. *Pošlji po e-pošti* (Send by email) is at the top of a show and of a venue. On a performance, *Pošlji podatke prizorišču* (Send details to the venue) starts with that venue's email address.

- **You choose what goes into it:** the parts of the page, single files, and single contacts. No file and no person is ticked from the start.
- **Never sent:** notes about contacts, who works, notes and problems of performances, and anything you can't see yourself.
- **Photos** are sent smaller and without what the camera noted, such as the place. Other files go as they are. All together may have 15 MB.
- **You are responsible for what you send,** and have to confirm that. It can't be taken back. The letter says who sent it, and a reply goes to that person.
- Everything is in the letter itself. It has no link into CUG, so nothing becomes public.
- The headings can be in Slovenian or English. What people wrote isn't translated.

The activity log keeps who sent which show or venue and when, but not to whom. One person can send 20 letters an hour.

## Printing a venue

*List za tiskanje* (Sheet to print), at the top of a venue, has its address, access, stage and remarks on A4. Tick what else should be on it: contacts, equipment, patches with all their heads, photos. It only has what you can see yourself, and never the shows. To get a PDF, choose that instead of a printer.

*List za izvedbo* (Sheet for the day), at the top of a performance and on the first page, is the same sheet for one date. It begins with the show, the day and the times, who works and with which task, the notes and what went wrong there the last time, and goes on with the venue, its contacts and the stage that is played on. Who works is on it only for the crew whose calendar it is. Equipment, patches and photos can be ticked as well.

## Seating plans

A venue's page has *Sedežni redi* (Seating plans), one for each way a space is set up. Rows are typed, not clicked together: `1-10: 1-12 | 13-24` is ten rows with an aisle in the middle, and the auditorium is drawn beside it while you type. Wheelchair places and seats with a restricted view are written the same way. [docs/seating.md](docs/seating.md) lists everything that can be typed.

*Naredi različico* (Make a variant) begins a new plan as a copy, for example without the orchestra pit. Under *Izvoz* (Export) a plan can be downloaded for the ticketing system pretix, or as a CSV table with a line for each seat. CUG doesn't sell tickets.

## Equipment in a spreadsheet

Below a venue's equipment are *Prenesi kot tabelo CSV* (Download as a CSV table) and *Uvozi iz tabele CSV* (Import from a CSV table). Excel, LibreOffice and Google Sheets open the table. Save it as CSV again; a workbook such as `.xlsx` is refused.

- Before anything is saved, you see what would change and what is new, and can leave out each change.
- A new row adds an item. An empty cell changes nothing, and nothing is ever deleted: to clear a field or archive an item, open it on the page.
- *Oznaka CUG* (CUG id) says which item a row is. Without it, an item with the same type, manufacturer and model is taken as the same one.
- A table of your own works too, if its first row has the names of the columns as in the downloaded one. Only *Model* is needed. Up to 2000 rows.

## Sharing venues with another CUG

*Izvozi prizorišča* (Export venues), below the list of venues, puts the venues you choose into a file. The other side opens *Uvozi prizorišča* (Import venues) and gets a preview first:

- **New** venues are added, unless you choose to skip them.
- **Imported before:** every difference is shown, and only what you tick is taken over.
- **Maybe already here:** venues with a similar name in the same town, or at the same place. Update the one that is here, only link the two, add it anyway, or skip it.

Contacts, shows, patches and uploaded files stay at home. A venue that not everyone can see goes out only if you confirm it. An imported venue doesn't count as checked, and one with uncertain data is marked until somebody confirms that it is still current.

From the console, with the rights of the user you name. Without further options it only adds what is new:

```bash
docker compose exec -T app php bin/console app:venues:import - --user=you@example.org --crew=your-crew --everyone --dry-run < venues.cug.json
```

`--fill` also fills gaps in venues that were imported before, `--replace` also replaces what differs. `--help` has the rest. [docs/exchange.md](docs/exchange.md) describes the file.

## Maps

Maps come from OpenStreetMap's servers, and so does the address lookup, *Poišči po naslovu* (Find by address). What they get to know:

- **The map server** gets the part of the map that somebody looks at, their IP address and the address of your site, because the browser fetches the pictures itself.
- **The lookup** gets the address, town and name typed into the form, and the address of your site, but nothing about the person: your server asks. Answers are remembered for 30 days.
- **"What is near me"** is worked out in the browser. The person's location isn't sent to CUG. The map server can guess it from the part of the map that is shown.

Both public servers are run by volunteers and have rules: [tiles](https://operations.osmfoundation.org/policies/tiles/), [lookup](https://operations.osmfoundation.org/policies/nominatim/). CUG asks only when somebody presses the button, at most once a second, and says who it is with `DEFAULT_URI`, so set that to the real address.

**If the lookup says that it isn't available,** look in `docker compose logs app`. `refuses this site` means that the public server has blocked it. CUG then stops asking for 12 hours, because a block ends only after a time without requests. The map still works, so the place can be picked by hand.

For more than a few crews, use a provider or a server of your own: `MAP_TILE_URL`, `MAP_ATTRIBUTION`, and `GEOCODER_URL` for a Nominatim server. `MAPS_ENABLED=false` turns off both, and nothing leaves your server. Coordinates can still be typed in.

Phones only tell a site where they are over HTTPS.

## Fixture library

In the patch editor, moving heads and other fixtures can be added from a GDTF file or found on [GDTF Share](https://gdtf-share.com/).

- **A file** is read in the browser and isn't uploaded. This needs no connection.
- **GDTF Share** needs an account there, which is free. Each person signs in with their own. The password goes through your server to `gdtf-share.com` and isn't stored or logged there. Whoever ticks *Zapomni si prijavo v tej napravi* (Remember this sign-in) keeps it in their own browser, encrypted with a key made from `APP_SECRET`. The list of fixtures is kept for that person for 24 hours at most. No fixture files are fetched.

Only the manufacturer, model, mode and number of channels go into the patch. Unbound 512 takes what each channel does from the same GDTF file on the phone.

Your server has to reach `gdtf-share.com` over HTTPS. `GDTF_SHARE_ENABLED=false` turns the library off; files still work.

## Lighting plot

A patch whose file says where its fixtures are is drawn on the stage plan of its space, with the bars you entered for that space, and listed bar by bar. This needs no setting.

`PLOT_EDIT_ENABLED=true` also lets people enter those places in the patch editor, name the bar a fixture is on, and add fixtures that have no address yet. It is off at first for a reason: such a patch is version 2 of the venue file, and only Unbound 512 from [v0.1.0-beta.3](https://github.com/gztproject/unbound512/releases/tag/v0.1.0-beta.3) on reads and writes that. An older app refuses to open such a patch, asks to be updated, and can't publish over it. Turn it on once the people who use your patches have that version, on an iPhone with the TestFlight build 52 or newer. A patch without places, heights, bars and fixtures without an address stays version 1 either way.

## Single sign-on with Authentik

Tested with Authentik 2026.11. Other OpenID Connect providers work the same way if they sign tokens with RS256 and send a list of groups.

**In Authentik**

1. Under *Directory, Groups*, make a group for each right you need, for example `cug-admins`, `cug-editors` and `cug-viewers`, and add people. With several crews, make groups for each crew.
2. Under *Applications, Applications*, create an application with a new provider. Name it `CUG`, with the slug `cug`.
3. Choose *OAuth2/OpenID* as the provider type, and set:

   | Field | Value |
   |---|---|
   | Authorization Flow | `default-provider-authorization-implicit-consent`, or the explicit one if people should confirm |
   | Client Type | Confidential |
   | Redirect URIs | Strict, `https://cug.example.org/login/oidc/callback` |
   | Grant Types | Authorization Code |
   | Signing Key | any certificate, such as *authentik Self-signed Certificate* |
   | Scopes | `openid`, `email` and `profile`, as selected by default. `profile` brings the groups |

4. Copy the client ID and the client secret.

**In CUG**

5. Fill in `.env`. The issuer is the address of the application with a slash at the end.

   ```ini
   OIDC_ENABLED=true
   OIDC_LABEL=Authentik
   OIDC_ISSUER=https://auth.example.org/application/o/cug/
   OIDC_CLIENT_ID=...
   OIDC_CLIENT_SECRET=...
   OIDC_ROLE_MAP=cug-admins=admin,cug-editors=editor@my-crew,cug-viewers=viewer@my-crew
   ```

   `my-crew` is the short name of the crew, shown in *Administration, Crews*. `some-group=admin@my-crew` is for whoever leads it. Somebody in several groups gets all of their rights, and the highest one in each crew. Somebody in none gets no access. A right that comes from a group can only be changed there, not on the crew's page.

6. Run `docker compose up --detach`. The login page now has a button for Authentik.

**If you already have a local account**, link it before you use the new button: sign in with your password, open your account page and choose *Link with Authentik*. Otherwise the button makes a second account, even if the email address is the same. An address alone proves nothing, so accounts are never joined by it.

**Put yourself in the administrators' group first.** From the first sign-in through Authentik, your rights and crews come from the groups, also for a linked account. They are read again at every sign-in, so a change takes effect at the next one, at most `SESSION_LIFETIME` later (12 hours by default).

Once everybody uses it, `LOCAL_LOGIN_ENABLED=false` hides the password form.

**Staying signed in.** Without it, everybody signs in through Authentik again after `SESSION_LIFETIME`. To let people stay signed in for 30 days after their last visit, as with a password:

1. In Authentik, open the provider and add *authentik default OAuth Mapping: OpenID 'offline_access'* to its scopes, under *Advanced protocol settings*. Without that scope Authentik gives out no refresh token.
2. In `.env`, set `OIDC_SCOPES=openid profile email offline_access` and run `docker compose up --detach`.

The sign-in page then has a tick, *Zapomni si me na tej napravi* (Remember me on this device), above the button for Authentik. The scope is asked for only when somebody ticks it. Whoever did is asked about at Authentik each time their session ends, without seeing anything of it: their groups are read again, so a right that was taken away is gone after at most `SESSION_LIFETIME`, and somebody who was disabled or removed there is signed out. If Authentik doesn't answer, people stay in for up to a day with the rights that they had, and are asked about again every few minutes. Signing out removes it from that device. How long a refresh token lasts is set in the provider, *Refresh Token validity*; 30 days there fits what the page promises.

**If it doesn't work**, the reason is in `docker compose logs app`:

| Message | Usual cause |
|---|---|
| `error "invalid_request"` | No grant type is selected in the provider |
| `HS256 is not supported` | The provider has no signing key |
| `error "access_denied"` | A policy in Authentik doesn't let this user in |
| `OIDC_ROLE_MAP names a crew that does not exist` | The short name of the crew is spelled differently |

## When nobody can sign in

**A forgotten password.** With [mail](#mail) set up and the password form on, the sign-in page has *Pozabljeno geslo?* (Forgotten your password?). It sends a link that signs in once, for ten minutes, and leads to where a new password is chosen without the old one. The page answers the same whether the address has an account or not. Accounts that sign in through the provider get no such link. An address gets at most three an hour.

If the provider is down, or there is no mail, this prints such a link:

```bash
docker compose exec app php bin/console app:user:login-link you@example.org
```

Add `--make-admin` if that account should also become a site administrator.

## Phones

CUG can be put on the home screen of a phone. The page for today offers that on phones and tablets, with a button or, where the browser has none, with the steps for that phone. Whoever answers isn't asked again on that device; the account page keeps the button and the steps. It then opens like an app, on the page for today.

- **Today** says where your crews go next, when, with whom, how to get there and whom to call.
- **The nearest venue** is on the same page once somebody allows their location. The browser works that out itself; the location isn't sent to CUG.
- **"Ali to še drži?"** (Is this still current?) is asked at a venue until somebody confirms it, and then again after 6 months. This counts for everybody, and a change can be reported at any time.
- **Without a connection** the pages you have opened stay readable for 30 days, with their photos and plans, and say how old they are. In the installed app this is on from the start; in a browser, turn it on under *Moj profil* (My profile). Contacts are kept too, and signing out deletes everything. The heads of a patch can be changed without a connection and published later; other changes need one.
- **Directions** open the phone's own navigation app: on Android the one it is set to use, or it asks, and on an iPhone Apple Maps. This needs the venue's place on the map.
- **Photos** can be taken straight from a venue, a show or a performance. Without a connection they wait on the phone. On Android, CUG is also in the menu for sharing photos from the gallery.
- **HTTPS is required** for all of this.

### Notifications

| | Notification | Email |
|---|---|---|
| Somebody puts you on a performance, with the question whether you can come | yes | yes |
| A performance you work on is cancelled, confirmed, moved or changed | yes | yes |
| Somebody takes you off a performance | yes | |
| The evening before a performance, from 18:00 | yes | |
| Your answer is still missing after two days | yes | |
| *For whoever leads a crew:* somebody says that they can't come | yes | yes |
| Somebody confirms that they are coming | | |
| A week before a performance somebody still hasn't answered | yes | |
| Something new or changed comes in from a [shared calendar](#shared-calendars) | yes | |

That is what everybody gets to begin with. Under *Kaj ti sporočimo* (What you are told) on *Moj profil*, each person ticks for each line what they want. Several things within a few minutes come as one, nobody is told what they did themselves, and nothing that depends on the time comes at night.

Each person turns notifications on for each device, on *Moj profil* or when the installed app offers it, and can send themselves a test there. On an iPhone they work only once CUG is on the home screen. Signing out turns them off on that device.

Email needs the [mail server](#mail). Without it the column isn't shown, and everything still comes as a notification.

There is nothing to set up. CUG makes a key for this the first time and keeps it in the `files` volume. It isn't in the backup: after a restore CUG makes a new one, and each device registers again when somebody opens the site on it. The server has to reach the internet: a notification goes through the push service of the browser's maker, such as Google, Apple or Mozilla, which can't read what is in it.

The container checks for work every minute by itself; you don't need cron. If that stops, site administrators see it on every page. To watch it from outside, let your monitor ask `/healthz/tasks`: it answers `ok`, or with status 503 and the time of the last run once that is more than 15 minutes ago. `/healthz`, which Docker judges the container by, only says whether the pages work.

### The Unbound 512 app

The page `/unbound512`, linked at the bottom of every page and beside the patches, says what the app is and that it is a beta, and offers it for download for Android.

For an iPhone or iPad the page only says how to get it: through TestFlight, by invitation. CUG hands out nothing for that. Whoever wants an invitation asks with the form for ideas, which goes to the address in `IDEAS_TO` and is kept in Administration, so pass such a request on to whoever sends the invitations for the app.

CUG comes without the app, so a site administrator adds it: switch on the administrator view, then *Upravljanje* (Administration), *Aplikacija Unbound 512*, and choose the APK. The version is taken from a file name like `unbound512-0.1.0-beta.2.apk`, or typed in. Everybody who is signed in then gets the version that was added last. The page shows the SHA-256 of the file; compare it with the one published with the app. Earlier versions stay until somebody deletes them.

### Connected apps

An app such as Unbound 512 signs in through the browser, with the same account as on the site. Everybody sees their connected devices on the account page and can disconnect them there. A phone has to sign in again after 90 days, or what you set in `DEVICE_LIFETIME_DAYS`.

- **Rights from groups** are read when somebody signs in, on the site or on the phone. To take them away from a phone at once, switch the user off in administration.
- **HTTPS is required.** If a phone gets "HTTPS required" although the address begins with `https://`, the proxy doesn't pass on `X-Forwarded-Proto`, or its address is missing in `TRUSTED_PROXIES`.
- **Keep `APP_SECRET`.** With a new one, every phone has to sign in again, saved sign-ins for GDTF Share are lost, and the addresses of shared calendars have to be entered again.

[docs/api.md](docs/api.md) is for whoever writes an app. To try the API without one, use [scripts/api-client.py](scripts/api-client.py); how to set it up is at its top.

### Claude

[Claude](https://claude.ai) can look up a venue on the web and hand it in to CUG, so that nobody has to copy anything. It can also read what you see here, for example to find out what is missing in a venue's equipment. It is off until you turn it on in `.env`, and then recreate the container with `docker compose up -d`:

```bash
MCP_ENABLED=true
```

Everybody then connects their own Claude, with their own account. The steps are also on the account page, under the connected devices, with the right address in them.

- **Claude on the web, on the computer or on the phone:** add a custom connector with the address `https://cug.example.org/mcp` and the client ID `claude`, without a secret. Anthropic's servers open that address, so CUG has to be reachable from the internet.
- **Claude Code:** run the command below once, then sign in with `/mcp`. It connects from your own computer, so a CUG in a local network works too.

```bash
claude mcp add --transport http --client-id claude-code --callback-port 8512 cug https://cug.example.org/mcp
```

Then ask, for example: *Find out what equipment the house of culture in Izmislek has and hand it in to CUG.* Claude answers with a link. Behind it is the same preview as for a file, with the pages that Claude read, and you choose what to take over. Until then it waits under *Uvozi prizorišča* (Import venues), for 30 days at most.

- **Claude sees what you see and no more,** and can't delete, publish, send or change anything. It gets no contacts and no files.
- **What it reads goes to Anthropic.** The page for signing in says so too. If that isn't all right for your data, leave it off.
- **What it hands in may be wrong.** It comes from web pages that anybody may have written. So look at it before you confirm.
- It is among the connected devices on the account page and can be disconnected there. Like a phone, it has to sign in again after 90 days.

## Update

Make a backup first. Then get the new source, also when you use a published image: `compose.yaml` comes from it, and without the new one, new settings in `.env` never reach the app.

```bash
git pull
```

With a published image:

```bash
docker compose pull app
```

If you build it yourself, run `docker compose build --pull` instead. Then, either way, start the new version:

```bash
docker compose up --detach --wait
```

When it starts, it updates the database by itself, before anybody gets in. That works completely or not at all. If it fails, the last command says that the app is unhealthy, the pages show a notice, and nothing in the database has changed, so you can also go back to the previous version. To see why it failed, or to try again:

```bash
docker compose exec app php bin/console app:database:update
```

Once the update has succeeded, going back needs the backup, because an older version may not fit the newer tables.

## Backup and restore

```bash
scripts/backup.sh
```

This saves the database and the files together in `backups/`, checks that every file is there, and leaves the site running. Pass another folder to save it elsewhere. The backup contains contact details, so keep it as safe as the site itself, and copy it to another machine. `.env` is not in it; keep that separately. If you restore with the same `APP_SECRET`, phones stay signed in.

Every backup is a whole copy, and none is removed unless you say how many to keep. For one every night, with the newest 14 kept, put this in the crontab of the user who runs the site:

```
30 3 * * * cd /srv/cug && scripts/backup.sh --keep 14 /srv/backups/cug
```

Older ones are removed only after the new one is finished and checked, and only folders that this script made. *Administration, Stanje* (Status) says when the last backup was made.

To restore, do steps 1 and 2 of [Install](#install), build or pull the image, and run:

```bash
scripts/restore.sh backups/cug-20260101-030000
```

It checks the backup, refuses to write into an installation that has anything in it, and at the end compares every file with the database. To compare them at any other time, run `docker compose exec app php bin/console app:files:verify`.

`scripts/check-backup.sh` tries all of it without touching your site: it starts a second, empty installation with its own containers, volumes and port, puts a venue with a file in it, backs it up, throws it away, restores it and compares. It takes about two minutes and needs Python 3. The checks on GitHub run it for every change.

### A second installation with the same content

For example a [testing version](#a-testing-version) beside the real one. Users with their passwords, crews, records and files all come along.

1. Do steps 1 and 2 of [Install](#install) in a new folder. A copy of the first folder works too, but change its `.env` before you run anything there. These have to be different from the first installation:

   ```ini
   COMPOSE_PROJECT_NAME=cug-test
   HTTP_BIND=127.0.0.1:8081
   DEFAULT_URI=https://cug-test.example.org
   APP_SECRET=...
   POSTGRES_PASSWORD=...
   ```

   - **`COMPOSE_PROJECT_NAME`** says which containers and volumes belong to this folder. Without it every folder is `cug`: on the same machine, starting the second one would replace the first one's containers and use its database. Don't change it later. Under a new name an installation starts empty, and its content stays under the old one.
   - **`APP_SECRET`** has to be a new one. With the same one, a link for signing in to one installation also opens the other.
   - **`POSTGRES_PASSWORD`** counts only when the database is made, so set it before the first start.

   The version in `CUG_IMAGE` has to be the same as in the first installation, or newer.

2. Check the name. This has to print `name: cug-test`:

   ```bash
   docker compose config | grep '^name:'
   ```

3. With single sign-on, add the new address to the redirect URIs of the provider that you already have, and keep `OIDC_ISSUER` as it is. People are recognised by it: with a second application in Authentik, everybody would get a new, empty account.

4. Run `scripts/backup.sh` in the first folder. Then, in the new one, build or pull the image, restore, and start:

   ```bash
   scripts/restore.sh /path/to/first/backups/cug-20260101-030000
   ```

   ```bash
   docker compose up --detach --wait --force-recreate app
   ```

5. Let your proxy send the new address to the new port.

In the new installation, people sign in again, connect their phones, turn on notifications and subscribe to their calendar links anew. The addresses of shared calendars have to be entered again. Invitations that are still open lead to the first installation. From then on the two know nothing of each other. The copy has the same contact details in it, so keep it as safe as the first.

**If the log says `password authentication failed for user "cug"`,** the database was made with another password than the one in `.env`. First check the name as in step 2, because this also happens when the folder uses the other installation's database. If the name is right, this gives the database the password from `.env`:

```bash
docker compose exec db sh -c 'echo "ALTER USER cug PASSWORD '\''$POSTGRES_PASSWORD'\''" | psql -U cug -d cug'
```

```bash
docker compose up --detach --wait --force-recreate app
```

## Development

```bash
docker compose -f compose.dev.yaml up --build --detach --wait
```

```bash
scripts/check.sh
```

The second command installs everything that is missing, updates the development database, and runs all the checks that CI runs. The functional tests run in four parts, each with its own database. The site is on `http://localhost:8081`; set `DEV_PORT` for another port. Create an administrator with `docker compose -f compose.dev.yaml exec app php bin/console app:user:create-admin`. The development database lives in memory and is empty after a restart.

**JavaScript libraries** are in `assets/vendor`, so neither the checks nor the image build fetch them. To see whether there are newer ones, and to get them:

```bash
docker compose -f compose.dev.yaml exec app php bin/console importmap:outdated
```

```bash
docker compose -f compose.dev.yaml exec app php bin/console importmap:update
```

Commit `importmap.php` together with `assets/vendor`; a test compares the two. A new library needs its licence in `LICENSES` and in that test.

**Our own JavaScript** has one check, `tests/js/check.mjs`: every script is read as a browser would read it, and `assets/gdtf.js` is tested on invented fixture files. It runs with the Node of the development image; the site itself needs none.

**Dependencies.** The checks also run every Monday, because two of them ask whether a library in use has a known weakness. Dependabot opens pull requests once a month for PHP libraries, GitHub Actions, FrankenPHP and PostgreSQL, see [.github/dependabot.yml](.github/dependabot.yml). It leaves the JavaScript libraries above and new major versions of PostgreSQL to you.

**Another language.** Copy the two `.sl.yaml` files in `translations/` to the new language code, translate them, and add the code to `enabled_locales` in `config/packages/framework.yaml`. The tests then check that no text is missing. Country names and dates come from the system; administration has its own translations in EasyAdmin.

**Releases.** See [docs/releasing.md](docs/releasing.md).

## Licence

AGPL-3.0-or-later, see [LICENSE](LICENSE). The files in `assets/vendor` were written by others and come with their own licences: the typeface Inter with the [SIL Open Font License](LICENSES/Inter-OFL-1.1.txt), the map library Leaflet with the [BSD 2-Clause License](LICENSES/Leaflet-BSD-2-Clause.txt), and [Stimulus](LICENSES/Stimulus-MIT.txt) and [Turbo](LICENSES/Turbo-MIT.txt) with the MIT License. Map data is © OpenStreetMap contributors. The GDTF logo isn't part of this licence: it stands beside "Powered by GDTF", as GDTF Share asks of those who use its list. If you run a changed copy for other people, set `SOURCE_CODE_URL` to the source of that copy; the footer links to it.
