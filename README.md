<img src="assets/images/icon.svg" width="96" alt="">

# CUG

*Vse visi na cugu.*

Where a small theatre or lighting crew keeps what it knows about venues and the shows it did there: the stage, power and rigging, the people to call, the equipment, plans, photos and lighting patches, and for each show where it played and what went wrong. Self-hosted, on a phone or a desktop. It starts in Slovenian, and everybody can switch to English.

A *cug* is what Slovenian stage crews call a fly bar.

Everybody has to sign in; nothing is public. Each venue, show, patch, contact and file is visible to everyone who is signed in, to one crew, or only to the person who made it.

Patches are the venue files of Unbound 512, an app for lighting over DMX. You can upload and download them on the site. The app will be able to do that by itself, through the [API](docs/api.md); its side isn't written yet, see [HANDOFF.md](HANDOFF.md).

- [Install](#install)
- [Behind your HTTPS proxy](#behind-your-https-proxy)
- [Users and crews](#users-and-crews)
- [Single sign-on with Authentik](#single-sign-on-with-authentik)
- [When nobody can sign in](#when-nobody-can-sign-in)
- [Phones](#phones)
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

4. Create the tables.

   ```bash
   docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
   ```

5. Create the first administrator. It asks for the address, name, password and the name of your crew.

   ```bash
   docker compose exec app php bin/console app:user:create-admin
   ```

The site now answers on `http://127.0.0.1:8080`. All other settings are explained in [.env.example](.env.example); after changing one, run `docker compose up --detach`.

Two volumes hold everything: `database` and `files`. The app runs as an ordinary user without any privileges.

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

**HSTS.** Set `Strict-Transport-Security` in the proxy if you want it.

## Users and crews

Administration is in the account page, for administrators only.

| | |
|---|---|
| **Viewer** in a crew | Sees what the crew has. Can keep private records and answer "Is this still current?" |
| **Editor** in a crew | Also adds and changes the crew's venues, shows, patches, contacts, equipment and files, and can delete its contacts |
| **Administrator** | Looks after users and crews, and deletes permanently. Not a member of any crew because of it, and doesn't see other crews' private records |

One person can be in several crews with a different right in each. [docs/decisions.md](docs/decisions.md#who-may-do-what) has the exact rules.

Users are switched off, not deleted, so that it stays clear who wrote what. Contacts can be deleted completely.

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

   `my-crew` is the short name of the crew, shown in *Administration, Crews*. Somebody in several groups gets all of their rights. Somebody in none gets no access.

6. Run `docker compose up --detach`. The login page now has a button for Authentik.

**If you already have a local account**, link it before you use the new button: sign in with your password, open your account page and choose *Link with Authentik*. Otherwise the button makes a second account, even if the email address is the same. An address alone proves nothing, so accounts are never joined by it.

**Put yourself in the administrators' group first.** From the first sign-in through Authentik, your rights and crews come from the groups, also for a linked account. They are read again at every sign-in, so a change takes effect at the next one, at most `SESSION_LIFETIME` later (12 hours by default).

Once everybody uses it, `LOCAL_LOGIN_ENABLED=false` hides the password form.

**If it doesn't work**, the reason is in `docker compose logs app`:

| Message | Usual cause |
|---|---|
| `error "invalid_request"` | No grant type is selected in the provider |
| `HS256 is not supported` | The provider has no signing key |
| `error "access_denied"` | A policy in Authentik doesn't let this user in |
| `OIDC_ROLE_MAP names a crew that does not exist` | The short name of the crew is spelled differently |

## When nobody can sign in

If the provider is down or a password is lost, this prints a link that works once, for ten minutes:

```bash
docker compose exec app php bin/console app:user:login-link you@example.org
```

Add `--make-admin` if that account should also become an administrator.

## Phones

An app signs in through the browser, with the same account as on the site. Everybody sees their connected devices on the account page and can disconnect them there. A phone has to sign in again after 90 days, or what you set in `DEVICE_LIFETIME_DAYS`.

- **Rights from groups** are read when somebody signs in, on the site or on the phone. To take them away from a phone at once, switch the user off in administration.
- **HTTPS is required.** If a phone gets "HTTPS required" although the address begins with `https://`, the proxy doesn't pass on `X-Forwarded-Proto`, or its address is missing in `TRUSTED_PROXIES`.
- **Keep `APP_SECRET`.** With a new one, every phone has to sign in again.

[docs/api.md](docs/api.md) is for whoever writes an app. To try the API without one, use [scripts/api-client.py](scripts/api-client.py); how to set it up is at its top.

## Update

Make a backup first.

With a published image:

```bash
docker compose pull app
```

If you build it yourself, get the new source and run `docker compose build --pull` instead. Then, either way, update the tables and start the new version:

```bash
docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction
```

```bash
docker compose up --detach --wait
```

## Backup and restore

```bash
scripts/backup.sh
```

This saves the database and the files together in `backups/`, checks that every file is there, and leaves the site running. Pass another folder to save it elsewhere. The backup contains contact details, so keep it as safe as the site itself, and copy it to another machine. `.env` is not in it; keep that separately. If you restore with the same `APP_SECRET`, phones stay signed in.

To restore, set up a new installation up to step 1, build or pull the image, and run:

```bash
scripts/restore.sh backups/cug-20260101-030000
```

It checks the backup, refuses to write into an installation that has anything in it, and at the end compares every file with the database. To compare them at any other time, run `docker compose exec app php bin/console app:files:verify`.

## Development

```bash
docker compose -f compose.dev.yaml up --build --detach --wait
```

```bash
scripts/check.sh
```

The second command installs everything that is missing, updates the development database, and runs all the checks that CI runs. The functional tests run in four parts, each with its own database. The site is on `http://localhost:8081`; set `DEV_PORT` for another port. Create an administrator with `docker compose -f compose.dev.yaml exec app php bin/console app:user:create-admin`. The development database lives in memory and is empty after a restart.

**Another language.** Copy the two `.sl.yaml` files in `translations/` to the new language code, translate them, and add the code to `enabled_locales` in `config/packages/framework.yaml`. The tests then check that no text is missing. Country names and dates come from the system; administration has its own translations in EasyAdmin.

**Releases.** See [docs/releasing.md](docs/releasing.md).

## Licence

AGPL-3.0-or-later, see [LICENSE](LICENSE). The typeface Inter comes with its own licence, the [SIL Open Font License](LICENSES/Inter-OFL-1.1.txt). If you run a changed copy for other people, set `SOURCE_CODE_URL` to the source of that copy; the footer links to it.
