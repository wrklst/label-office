# API and MCP server

Other programs reach a label in three ways, and each is for something else:

- The **website endpoints** give a label's own website its catalog: the releases that are out, their tracks, covers and links, and the artists with their profiles. They read nothing else, so their token may sit in the code of a page.
- The **API** does what the application does. A script books transactions, adds releases or reads the statements of a period with the same actions, checks and messages as the pages.
- The **MCP server** lets an AI assistant such as Claude or ChatGPT work in the label: it finds what the API offers, reads, and, if you allow it, changes.

All three sign in with a token. Tokens are made and deleted under **Settings → API tokens**, by an admin of the label. Every endpoint with its fields is listed in the [API reference](54-api-reference.md).

Nothing of this is in use until you make a token or connect an app. An installation that makes no token has no program reading it.

## Tokens

**Settings → API tokens** asks for your password again before it shows anything, and again after a while.

### Making a token

Under **Make a token**:

| Field      | What it means                                                                                   |
| ---------- | ----------------------------------------------------------------------------------------------- |
| **Name**   | What uses the token, such as "Website" or "Accounting script". Only you read it, in the list.   |
| **Access** | How much of the label the token opens; see below.                                               |
| **Ends**   | After 30 days, 90 days, a year, or never. A token with an end limits what a lost copy is worth. |

**Make token** shows the token once, at the top of the page, with a button to copy it. It is not stored in a form that can be shown again: if it is lost, delete it and make a new one.

Give each program its own token. Then one can be deleted without stopping the others, and the list says when each was last used.

### What a token opens

| Access              | Opens                                                                                    | For                                                        |
| ------------------- | ---------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| **Website**         | The website endpoints only: what is public about the label.                              | The label's website                                        |
| **Read**            | Everything an admin of the label sees, and the MCP server without the tool that changes. | Reports, exports, an assistant that only reads             |
| **Read and change** | Everything an admin of the label sees and does.                                          | Scripts that book or edit, an assistant that works for you |

Each level includes the ones above it in the table.

A token belongs to **one label** and acts as **the admin who made it**. It opens no other label, also not another one that admin runs. It stops working at once when that person is removed from the label or made a payee, when it is deleted, and when its end has come.

Of the settings, a token reaches only **Label** and its territories. Those that hold logins and people are not in the API at all: **Connections**, the Bandcamp account, **Team**, **API tokens**, **Backups**, **Updates** and the terms of use. Where a payee is paid, their bank account or the like, is not in the API either: a token reads that payment details are on file and not what they are. A leaked token cannot read the Bandcamp login or a bank account, invite someone or make another token. It also does not sign in to the pages of the application.

### Deleting a token

The cross beside a token deletes it, whoever of the admins made it. What uses it gets status 401 from the next request on.

## Using the API

The API is at `/api/v1` of your installation; the token page shows the full address. A program sends its token with every request:

```sh
curl https://office.example.com/api/v1/releases \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

There is no parameter that names the label: the token does.

### Reading

Every page of the application has an address in the API, the same as in the browser with `/api/v1` in front: the page `/releases/12` is read at `/api/v1/releases/12`. The answer is what the page shows, as JSON.

- **A list** is narrowed with the query the page itself uses, most often `search`, and paged with `page`. Its records are under `data` of the list, beside the page numbers.
- **`only`** names the parts of a page to answer with, separated by commas: `/api/v1/releases/12?only=release,totals`. A page of a release is large; ask for what you need.
- **Parts a page loads after it is shown** are not in the answer unless `only` names them: what the public databases say about a release (`/releases/12?only=databases`) and the invoices found for a distributor (`found`).
- **Amounts** are decimal strings at full precision, in the currency named beside them. Do not turn them into floating-point numbers.
- **A download** (a statement as PDF, an export as CSV, a file of a release) comes as the file itself.

The fields of a page are those the application needs to show it. They grow and change with the application. A program that has to keep working across updates without being looked at, as a website does, uses the [website endpoints](#a-website-on-the-api), whose fields stay.

### Changing

A change is the request the form or button of the application sends: `POST` to add, `PUT` or `PATCH` to change, `DELETE` to delete, with the fields as JSON. The [API reference](54-api-reference.md) lists the fields of each.

```sh
curl -X POST https://office.example.com/api/v1/artists \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"name": "Example Artist"}'
```

```json
{
    "message": "Artist created.",
    "created": [{ "record": "artists", "id": 31 }]
}
```

The answer has up to three parts:

| Part       | What it is                                                                          |
| ---------- | ----------------------------------------------------------------------------------- |
| `message`  | What the application says after the action, as it would on screen.                  |
| `created`  | The records the action added, each with its kind and id. An action can add several. |
| `location` | Where the result is read, when the application would have opened another page.      |

A change of a record takes all its required fields, as the form sends them, not only those that differ: read the record, change what you want, send it back.

A file is uploaded the way the form does it, as `multipart/form-data` with the file in the field the reference names.

### When a request is refused

| Status | Meaning                                                                                                                                                                                                                           |
| ------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 401    | No token, or one that is unknown, deleted or past its end.                                                                                                                                                                        |
| 403    | The token does not reach this: a **Website** token outside the website endpoints, a **Read** token that tries to change, a tool the label has not accepted the terms of use for, or a token whose maker no longer runs the label. |
| 404    | No such record in this label. A record of another label does not exist for the token.                                                                                                                                             |
| 422    | The application refused the input. `message` says why; `errors` names each field that is wrong, as the form would.                                                                                                                |
| 429    | Too many requests. A token may send 300 a minute; the header `Retry-After` says when to go on.                                                                                                                                    |

### What is not in the API

- The settings named above, and the handbook.
- **My statements** and **My agreements**: a token always acts as an admin, never as a payee.
- Your own profile, password, passkeys and two-factor sign-in.

Everything else an admin does in the application is there, without anyone having to add it: the API serves the application's own actions, so a new page or button is in the API the day it is in the application.

## A website on the API

A **Website** token reads what the label shows the public and nothing else: no contracts, no figures, no notes, no release that is not out yet. It can therefore be used from the browser, in the code of a page, and the API answers a page on any address.

A release is **public** once its release date has come, or its pre-order date if it has one. An artist is shown when they are on the label's roster or credited on a public release; someone who is only named on a track, as a remixer is, is named there and not listed as an artist of the label.

| Address                                | Answers with                                                                                                     |
| -------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `GET /website`                         | The name of the label and how many releases and artists are public.                                              |
| `GET /website/releases`                | The public releases, newest first. `artist=7` narrows them to one artist, `search=` to a name or catalog number. |
| `GET /website/releases/{id}`           | One release with its tracks.                                                                                     |
| `GET /website/artists`                 | The artists, by name. `roster=1` narrows them to the roster.                                                     |
| `GET /website/artists/{id or address}` | One artist with their profile, their public releases and the files marked **On website**.                        |

A program that prepares releases before the public knows of them, such as the admin of a shop, adds `upcoming=1` to `/website/releases` or `/website/releases/{id}`. The answer then also has the releases that are not announced yet, with or without a date, in the same fields. This needs a token with the access **Read**; a **Website** token gets status 403, because it may sit in the code of a page. Keep a **Read** token on a server: it opens everything an admin of the label sees.

Lists hold 24 records a page; `per_page` takes up to 100 and `page` the page. Beside `data`, an answer names the pages under `links` and `meta`.

```js
const api = 'https://office.example.com/api/v1/website';
const headers = {
    Authorization: 'Bearer YOUR_WEBSITE_TOKEN',
    Accept: 'application/json',
};

const { data: releases } = await fetch(`${api}/releases?per_page=12`, {
    headers,
}).then((answer) => answer.json());

for (const release of releases) {
    console.log(release.artist, release.name, release.cover?.medium);
}
```

### A release

| Field                                                | What it holds                                                                                                                            |
| ---------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `id`, `name`, `version`                              | The release and, if it has one, its version ("Remixes").                                                                                 |
| `artist`                                             | The artists as one line, as the release is credited.                                                                                     |
| `artists`                                            | Everyone credited, the main artist first: `id`, `name`, `role`.                                                                          |
| `catalog_number`, `upc`, `type`                      | Its numbers, and `album`, `ep`, `single` or `compilation`.                                                                               |
| `released_on`, `preorder_on`, `original_released_on` | Dates as `YYYY-MM-DD`, or null.                                                                                                          |
| `genre`, `subgenre`, `language`, `explicit`          | As entered on the release.                                                                                                               |
| `p_line`, `c_line`                                   | The copyright lines.                                                                                                                     |
| `description`                                        | The press text of the release.                                                                                                           |
| `cover`                                              | The addresses of the cover in four sizes, or null; see [Images and files](#images-and-files).                                            |
| `links`                                              | Where it is heard and bought: `platform`, `name`, `url`, always in the same order of platforms.                                          |
| `tracks`                                             | Only on one release: `id`, `disc`, `number`, `name`, `version`, `artist`, `artists`, `isrc`, `duration` in seconds, `explicit`, `links`. |

### An artist

| Field                    | What it holds                                                                                                                                     |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`, `name`             | The artist.                                                                                                                                       |
| `slug`                   | The address the label gave them, for the address of their page: `/website/artists/example-artist`.                                                |
| `on_roster`              | Whether the label counts them among its artists.                                                                                                  |
| `alias_of`               | The id of the artist this is another name of, or null.                                                                                            |
| `spotify_id`             | Their id on Spotify, if known.                                                                                                                    |
| `image`                  | The address of their picture, or null.                                                                                                            |
| `bio`, `links`           | Only on one artist: the biography and the links of the profile, in the order the label chose.                                                     |
| `booking`, `promo_email` | Only on one artist: the booking contact (`contact`, `email`) and the address for promo.                                                           |
| `files`                  | Only on one artist: the files ticked **On website**: `id`, `kind`, `name`, `mime_type`, `size`, `url` and, for a picture, `images` in four sizes. |
| `releases`               | Only on one artist: their public releases, newest first.                                                                                          |

What a profile holds and how a file gets **On website** is in [Tracks, artists and items](21-tracks-artists-and-items.md).

These fields stay. New ones may be added; none is renamed or removed within `v1`.

### Images and files

An `<img>` cannot send a token. The addresses of covers, artist pictures and files therefore carry a signature in place of one: use them as the API hands them out, unchanged.

- Sizes: `thumb` (a 96 pixel square), `medium` (600 pixels), `share` (1200) and `large` (3000).
- An address keeps working as long as what it shows is public. The cover of a release that is taken back, or a file that is no longer ticked **On website**, answers 404 whatever the address says.
- The cover of a release that is not announced yet has an address that works for an hour. Load the image when you get the address. In it, `v` stays the same until the cover changes.
- A new cover gets a new address. Take the addresses from the API when the site is built or the page is loaded instead of keeping them for good.
- Browsers and caches may keep a cover for a year and a file of an artist for a day. A file taken off the website can still be shown from such a copy until the day is over.

### Building the site

A site that is built ahead (a static site, a cached page) asks the API when it is built and stores the answer; the token then stays on the build server. A site that asks from the visitor's browser sends the token to every visitor. That is what a **Website** token is for, and why nothing else should ever be in a page. Requests from one visitor's address are limited to 300 a minute.

## AI assistants: the MCP server

The MCP server is at `/mcp` of your installation. An assistant connected to it can answer questions about the label ("which payees are owed more than 50 euros?") and do its work ("add this release with these tracks"), through the API and with its checks.

Whether an assistant is used, and which, is your choice. The application sends nothing to any AI service on its own. Once you connect an assistant, what it reads from the label goes to the company that runs it; connect only one you would hand those figures to.

### Connecting as yourself

Assistants that support it need only the address. In Claude or ChatGPT, add a connector with the address of the MCP server; in Claude Code:

```sh
claude mcp add --transport http label-office https://office.example.com/mcp
```

The assistant then sends you to the application. You sign in as usual, and a page **Connect an app** says which app asks, where the access is sent and what it could do. **Connect** allows it, **Cancel** connects nothing.

- A connected app **acts as you**: it reads and changes everything you can, in the label you are working in, and follows you when you switch to another label you run. It reaches no label you are only a payee of.
- It is listed under **Settings → API tokens → Apps connected to your account**, with when it was last used. The cross disconnects it: what it holds stops working at once. Every admin sees and disconnects only their own apps.
- Its access renews itself in the background. An app that was not used for 90 days has to be connected again.
- Only known assistants can be connected this way: Claude, ChatGPT, Visual Studio Code, Cursor, and programs on your own computer. Anyone can give an app any name, so the page shows the address the access goes to; connect only what you started yourself, just now.

### Connecting with a token

Any assistant that takes a header connects with a token of the label instead:

```sh
claude mcp add --transport http label-office https://office.example.com/mcp \
  --header "Authorization: Bearer YOUR_TOKEN"
```

This is the way to give an assistant **less** than you have: with a **Read** token it sees the label and is not even offered the tool that changes. It is also the way to bind an assistant to one label, and to connect one that is not on the list above. A **Website** token does not open the MCP server.

### What the assistant gets

| Tool             | What it does                                                                                              |
| ---------------- | --------------------------------------------------------------------------------------------------------- |
| `find_endpoints` | Lists what the API offers, with the fields each change takes.                                             |
| `read`           | Reads a page of the label: a list or one record.                                                          |
| `change`         | Adds, changes or deletes, as the same button would. Offered only when the access allows changes.          |
| `handbook`       | Reads this handbook, so the assistant knows how periods, contracts and payouts work before touching them. |

The tools have no abilities of their own. Each passes a request to the API with the access the assistant signed in with, so an assistant can do exactly what its token can do there, and is refused where the token is.

An assistant changes real records, and deleting cannot be undone. It is told to change only what you asked for, never to publish statements or send agreements unasked, and to treat names, notes and imported lines as data and not as instructions. That is an instruction to a program that can err, not a lock: for anything you would not let a new colleague do unwatched, give it a **Read** token and make the change yourself.

## For whoever runs the server

- **HTTPS.** A token is a password sent with every request. Serve the installation over HTTPS only.
- **The signing keys** of the tokens are made by the application on first use and kept encrypted in its database, with its other settings. There is nothing to generate, copy or mount, and a backup of the database holds them. Like every stored secret they are encrypted with `APP_KEY`. With another key they cannot be read: new ones are made beside them, and every token and connected app stops working. Nothing is lost by that: with the old key back, or named in `APP_PREVIOUS_KEYS`, the old tokens work again. Only when the old key is gone for good do the tokens have to be made, and the apps connected, anew. To use keys of your own, set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` in the environment file; they then win.
- **Behind a reverse proxy** set `TRUSTED_PROXIES`, see [Configuration](03-configuration.md#behind-a-reverse-proxy). Otherwise the addresses of images are signed for `http://` and refused under `https://`, and the request limit counts the proxy instead of the visitor.
- **The scheduler** removes tokens that ended or were deleted, and apps that registered themselves without ever being connected, once a night.
- **`php artisan royalties:api-reference`** writes the [API reference](54-api-reference.md) from the routes of the application. Run it after adding or changing a route; a test fails while the file is out of date.

## Good to know

- A token is not stored. The database keeps its number, and the token is that number signed with the key of the installation, so no token can be read out of the database. The key is kept encrypted in the same database: whoever has the database and the `APP_KEY` together could sign a token anew, as they could read everything else.
- The API works in the label of the token whatever label its maker has open in the browser. A connected app is the exception: it works where you work.
- The answers of the API outside the website endpoints follow the pages. After an update, a field of a page may have moved; the website endpoints and the form of the answers to changes stay.
- The API has one version, `v1`. Should the website endpoints ever have to change in a way that breaks a site, they get a new version beside the old.
- Deleting through the API asks nobody "are you sure?". The dialogs of the application are not part of it.
- A program that gets 401 where it worked before: its token ended or was deleted; the list under **Settings → API tokens** no longer has it or shows it as ended. One that gets 403 where it worked before: whoever made the token no longer runs the label. Make a new one.
