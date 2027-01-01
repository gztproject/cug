# Exchanging venues

A venue can go from one CUG to another as a file. This page describes that file, version 1, for people who write or read one. How to use it is in the [README](../README.md#sharing-venues-with-another-cug), and why it is like this in the [decisions](decisions.md#exchanging-venues).

- [cug-exchange-1.schema.json](cug-exchange-1.schema.json) is the exact form. A test compares it with the reader.
- [example.cug.json](example.cug.json) is an invented example with every kind of field.

Claude hands venues in in the same form, see the [README](../README.md#claude). The descriptions in the schema are written for it too.

## Rules

- One JSON file in UTF-8, named `something.cug.json`. `format` is `cug-exchange` and `version` is `1`. A reader refuses a higher version. It ignores fields that it doesn't know.
- `source` says who wrote the file. `source.id` is a UUID that never changes, `source.name` is for people. A CUG makes its own id when its database is set up, and a backup keeps it.
- Every venue, space, piece of equipment and seating plan has an `id`, a UUID that is the same in every file from that source. **The pair of `source.id` and the venue's `id` decides whether it is the same venue,** never its name. A link has no id; its address is what makes it the same.
- **Missing, `null` and empty all mean "not known".** They never erase anything.
- A venue needs an `id`, a `name` and at least one space.
- Lengths are in metres, times in ISO 8601 with a time zone, countries in ISO 3166-1 alpha-2. Coordinates come in pairs.
- `access` and all `remarks` are Markdown. HTML in them is shown as text.
- Addresses begin with `http://` or `https://` and hold no user name or password.

## More than facts

| Field | What it is |
|---|---|
| `address`, `postal_code` | Street and number, and the postal code, which readers from before 0.1.0-beta.8 leave out. Older files have it in `address` if at all |
| `phone`, `email` | The house's general ones, such as the box office. Not those of a person |
| `links` | Documents that are elsewhere on the web: `title`, `url`, `kind` and `format`. Only the address is kept, nothing is fetched |
| `provenance` | How the source knows: `confidence` (`high`, `medium`, `low`), `checked_on`, `notes`, and `sources`, the pages it was read from |
| `origins` | Where the venue was before, see below |

## Equipment

`kind` says where a piece of equipment belongs, `category` says what it is in somebody's own words, such as "Profile spots".

| Group | `kind` |
|---|---|
| Sound | `sound_system`, `sound_monitor`, `sound_console`, `sound_microphone`, `sound_other` |
| Light | `light_fixture`, `light_console`, `light_dimmer`, `light_control`, `light_effect`, `light_other` |
| Video | `video_projector`, `video_screen`, `video_camera`, `video_control`, `video_other` |
| Other | `other_rigging`, `other_stage`, `other_power`, `other_intercom`, `other_other` |

- `kind` may be missing, and files from before it existed don't have it. The list can grow: a reader takes a value that it doesn't know as missing, and doesn't refuse the venue.
- `category` is always there, because older readers insist on it. When nobody wrote anything, it repeats the value of `kind`, and a reader that knows `kind` leaves it out.

## Bars

A space has what lights hang or stand on in `bars`, up to 150 of them, each with a `name` and a `kind`: `fly_bar`, `truss`, `bridge`, `boom`, `stand` or `floor`. Where it is comes in metres from the middle of the front edge of the stage, the same way as the places of heads in a [patch](decisions.md#patches): `distance` behind the edge (negative in front of it), `offset` of its middle to the right as the audience sees it, `length` and `height` above the stage floor. `load` is in kilograms. `angle` says how the bar is turned, in whole degrees from -90 to 90: without it the bar runs across the stage, with 90 along it, and a positive angle takes the end at the audience's right towards the back wall. `distance` and `offset` then say where its middle is.

- Everything but the name may be missing. A reader takes a `kind` that it doesn't know as `fly_bar`.
- A head of a patch names its bar, so a name is there once in a space. Of two with the same name a reader keeps the first.
- The bars of a space are compared as a whole: whoever imports takes all of them or none.
- Readers from before 0.1.0-beta.12 leave them out. Readers from before 1.1.0 leave out the `angle`, so there a turned bar runs across the stage.

## Seating plans

A space has them in `seating`, each with a `name`, `remarks` and up to 60 `sections`. A section has a `name`, a `side` (`centre`, `left` or `right`, for somebody who looks at the stage) and `rows`, the text that [seating plans](seating.md) are written in. `accessible` and `restricted` name places for wheelchairs and seats with a restricted view in the same way.

- `side` may be missing, and a reader takes a value that it doesn't know as `centre`.
- A plan is compared as a whole: whoever imports takes all of its sections or none.
- Readers from before 0.1.0-beta.8 leave the plans out.

## Passed on

When B imports a venue from A and exports it, the venue has B's `id`. `origins` keeps the others, the oldest first:

```json
"origins": [
  {
    "source_id": "A's source.id",
    "source_name": "A",
    "id": "the venue's id at A",
    "provenance": { "confidence": "low", "notes": "Read from the web page." }
  }
]
```

C remembers all of them and B's own. So C recognises the venue again whether the next file comes from A or from B.

Spaces, equipment and seating plans only have the id of whoever wrote the file. If C first hears from B and then from A, it finds the venue by its origin, and the spaces and seating plans by name.

## Limits

4 MB, 500 venues, 5000 spaces, pieces of equipment, links and seating plans together, and for each venue 20 origins. All seating plans together may have 500,000 seats, one plan 10,000. A file that is too large, or isn't such a file at all, is refused as a whole. A mistake in one venue only stops that venue.

## Not in the file

Contacts, shows, patches, uploaded files, feedback, users, crews, who keeps a venue and who sees it. Whoever imports chooses the last two.

Version 1 leaves room for more: shows, contacts and patches as further lists beside `venues`, and stored files as a ZIP with this file inside. An older reader ignores the lists.
