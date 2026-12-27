# Seating plans

A space has any number of seating plans, for example with and without an orchestra pit. A plan consists of sections such as the stalls or a box. How to use them is in the [README](../README.md#seating-plans), and why it is like this in the [decisions](decisions.md#seating-plans).

## Rows

Each line is a row, or several rows that are alike: first the rows, then a colon and the seats from left to right. Left and right are what somebody in the audience sees when they look at the stage.

| Line | Meaning |
|---|---|
| `1-10: 1-24` | Ten rows with 24 seats each |
| `1-10: 1-12 \| 13-24` | With an aisle in the middle |
| `1-10: 24-1` | Numbered from right to left |
| `1-10: odd 19-1 \| even 2-20` | Numbered from the middle. `lihi` and `sodi` mean the same |
| `11: 1-5 _ _ 8-24` | Two seats are missing, and their place stays empty |
| `A-F: 1-16` | Rows with letters |
| `3, 5 7: 1-4 12a` | Spaces and commas both separate. A name has up to ten letters and digits |
| an empty line | A cross-aisle |

Wheelchair places and seats with a restricted view are written the same way: `1: 1-4`, or `1-10: 1 24` for the outermost seats of ten rows. Only seats that exist can be marked.

A plan has at most 10,000 seats, and a line at most 500 rows or seats.

## The drawing

The stage is at the top. Sections in front of it are behind each other in the order in which they are typed. Those at the sides are turned to the middle, with their first row nearest to it. Rows with the same number of aisles keep them in one line; everything else is centred. **The drawing isn't to scale.**

## Export

| File | What it is |
|---|---|
| `….pretix.json` | A seating plan for [pretix](https://pretix.eu), in the form of [its schema](../tests/Support/pretix/seating-plan.schema.json). A test compares them |
| `….csv` | One line for each seat, in UTF-8 with semicolons: section, row, seat, wheelchair place, restricted view |

In the pretix file

- every section is a zone, and the stage is one without seats,
- every section, its wheelchair places and its seats with a restricted view are categories of their own, so that each can become its own ticket,
- `seat_guid` is made of section, row and seat, for example `Stalls-1-12`. pretix recognises a seat by it when it gets a newer plan, so **renaming a section makes new seats there**.

The names of the categories and the stage are in the language of whoever downloads the file.

pretix takes a plan through its API, as the `layout` of a [seating plan](https://docs.pretix.eu/dev/api/resources/seatingplans.html). Its documentation says that the schema still changes, so compare the copy here with the current one before relying on it. **No plan has been imported into a real pretix yet.**
