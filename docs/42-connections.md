# Connections

The services a label works with and the logins of the outside services it uses are set up under **Settings → Connections**, by an admin of the label: Zebralution, Bandcamp, Subvert and Rightz Audio, the web search for the airplay research and for finding a release's pages, the AI service that reads receipts, and Lexware Office for invoicing distributors. The installation's own admin also chooses the file storage there. Nothing on this page needs access to the server.

## How the page works

**Settings → Connections**, by an admin of the label, shows everything the label works with as cards. Every card says what the service is, what it is for and whether it is connected, and holds its own switch, options or credentials. A card saves only what it shows: saving one never changes another card or **Settings → Label**.

There are two kinds of card:

- A **service** the label can work with: Zebralution, Bandcamp, Subvert and Rightz Audio. Each has a switch, **The label works with …**, and a **Save** button.
- A **login** to an outside service: the web search, receipt reading, Lexware Office and, for the installation's admin, the file storage.

Each card carries a badge. A service shows **Switched off** when its switch is off; the Bandcamp card otherwise shows **Connected** or **Not connected**, and the other service cards show no badge. A login card shows **Connected**, **Not connected** or, for the web search that the server's environment file already provides, **Set on the server**. The file storage card always says **Connected**.

A login card has two states.

- **Not connected**: a form. **Test and connect** tests what you entered against the service and stores it only when the test passes.
- **Connected**: the card names the service and shows a hint of what is stored, such as the last four characters of a key. The cross on the card disconnects: a dialog **Disconnect {card}?** says what is deleted, and **Disconnect** confirms. The stored secrets are deleted and the form comes back for a new connection.

Secrets are stored encrypted and never shown again.

### Changing a connection

- **Receipt reading**: **Change model** switches the model without entering the key again; see below.
- **Web search** and **File storage**, when they come from the server's environment file: the card says so and offers **Connect a different login** or **Connect a different storage**. The environment's connection stays in use until the new one passes its test.
- **Bandcamp**: the account, the start date and the weekly sync are changed on the Bandcamp page, and **Load accounts from Bandcamp again** fetches the list anew; see [Bandcamp](11-bandcamp.md).
- Anything else: disconnect it and connect anew.

## Services

A label that never chose works with all five, so nothing disappears for an existing label. Each card says what the switch hides in its hint: "Switched off, the label no longer sees its … What is imported stays." Switching a service off hides what is built for it and keeps everything already imported or entered. The generic delivery package (**Full package**), the **Metadata CSV** and the **Metadata JSON** are never hidden. Other chapters name the same control "the label works with" the service.

| Service          | Kind           | What the switch shows                                                                                                                                                                                                          |
| ---------------- | -------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Zebralution**  | Distributor    | The **Zebralution ZIP** under **Delivery** on a release, its genres as suggestions on the release form, its statement layouts in the source list on **Import a file**, and the link to its analytics export on **Play counts** |
| **Bandcamp**     | Shop           | The **Bandcamp ZIP** under **Delivery**, its statement layouts in the source list, the weekly sync and the Bandcamp page                                                                                                       |
| **Subvert**      | Shop           | The **Subvert ZIP** under **Delivery**                                                                                                                                                                                         |
| **Rightz Audio** | Rights society | Its statement layouts in the source list; its airplay comes in with them                                                                                                                                                       |
| **DDEX**         | Format         | The **DDEX message** under **Delivery** on a release, and the same message in the full package                                                                                                                                 |

A download of a switched-off service answers "not found", and the weekly Bandcamp sync skips the label, also when it is started on the command line with `--label`. A statement of a switched-off service is still recognised when uploaded with **Detect automatically**.

### Zebralution

Besides the switch, the card holds what goes into every metadata sheet: **Zebralution number** (the number Zebralution gave the label), **Country of origin**, **Price group** and **Rights in compositions and lyrics**. See [Files, audio and delivery](22-files-audio-and-delivery.md#the-zebralution-zip).

### DDEX

DDEX is not a company the label has an account with but the format distributors and stores exchange release data in. The card is used by one feature: the **DDEX message** under **Delivery** on a release, which is also put into the full package; see [Files, audio and delivery](22-files-audio-and-delivery.md#the-ddex-message).

A message names who sends it and who receives it by their DDEX party IDs, so the card holds:

- **Party ID of the label.** DDEX gives it to every organisation that takes out its implementation licence. The licence is free and is needed by whoever works with DDEX's standards; the form at [dpid.ddex.net](https://dpid.ddex.net/) asks for it and answers with the party ID by email.
- **Party ID of the recipient** and **Name of the recipient.** Whoever takes the message, a distributor or a store, tells you their party ID. The name is optional.

A party ID is printed with hyphens, such as `PA-DPIDA-2014120301-U`, and written into a message without them; type it either way. Without both party IDs the message is not made, and the release page says so.

### Bandcamp

Besides the switch, the card holds the two options that apply to uploaded Bandcamp reports and to the automatic sync alike:

- **Do not deduct 1% from Bandcamp net amounts.** By default 1% is taken off each Bandcamp line to cover payout fees. Tick it to book the net amount as reported.
- **Skip physical and merch sales.** Imports downloads only, for labels that account physical sales elsewhere.

When the label is connected the card also shows the weekly sync and the last sync, with a link to the Bandcamp page; when it is not, the link reads **Connect your Bandcamp account**. The page, with the credentials, the account and the sync, is described in [Bandcamp](11-bandcamp.md).

## Web search

Searches Google through [DataForSEO](https://dataforseo.com) for two things: the airplay research looks tracks up, and **Find links** on a release searches once for its pages on music platforms. Without a login, the airplay research cannot run, and Find links uses only the lookups that need no login.

1. Create an account at DataForSEO and add credit.
2. In their dashboard open **API Access**. It shows an **API login** and an **API password**. The API password is not the one you sign in to their website with.
3. Enter both under **Web search** and choose **Test and connect**.

The login is checked with DataForSEO; one it refuses is not stored.

While the server's environment file provides the login, the card says so, with **Set on the server**, and **Connect a different login** opens the form for the label's own. The same card holds the **Airplay research countries**: one to ten two-letter country codes separated by spaces or commas, for example `DE GB US`. Every track is searched once per country, and each search is billed. Below them, **Let the AI service say what kind of site a finding is on** lets the research ask the AI service of the label about a site nobody has categorised yet; it is off until you tick it, and what is sent and how to correct an answer is described under [Airplay](23-airplay.md#the-site-register). **Save research settings** stores both, and only them. What the research does and costs is described in [Airplay](23-airplay.md).

## Lexware Office

Used under **Importing → Invoices**, for the statements Zebralution and Rightz Audio pay only once you have invoiced them: it creates invoice drafts in [Lexware Office](https://www.lexware.de/office/), links the invoices you wrote there to their statements, and reads whether and when they were paid; see [Invoicing distributors](13-invoicing-distributors.md). Nothing is finalized or sent from here. Without it you record invoices by hand.

1. In Lexware Office open [app.lexware.de/addons/public-api](https://app.lexware.de/addons/public-api) and create an API key with access to the profile, contacts, invoices, vouchers and payments. The public API needs a Lexware Office plan that includes it.
2. Enter the key under **Lexware Office** and choose **Test and connect**.

The key is checked by reading the account it belongs to; one Lexware refuses is not stored. The card then shows the account's name, whether its invoices carry VAT, and the end of the key. **Disconnect Lexware Office** deletes the key; invoices recorded here stay, with their links to Lexware Office.

## Receipt reading

An AI service can read vendor, date, amount and category off the receipts you upload under **Label → Overheads**. Without a service, receipts are stored and booked by hand. The same service says what kind of site the airplay research found, when you turn that on under **Web search**; see [Airplay](23-airplay.md#the-site-register).

With a service connected, reading is a choice, never automatic. Each upload on **Label → Overheads** offers **Enter by hand** and **Read with AI**; **Enter by hand** is the default and the last choice is remembered in the browser. A receipt that was uploaded can be read afterwards with **Read with AI** on its row, or again with **Read again**. A receipt that is not read is not sent anywhere. What the AI reads is a proposal: it fills the fields of **Book as cost**, and you check and correct them. See [Profitability and overheads](33-profitability-and-label-costs.md).

| Service                                                   | What you enter                                           |
| --------------------------------------------------------- | -------------------------------------------------------- |
| **Infomaniak AI Tools**                                   | An API token, your **Product ID** and a **Model**        |
| **OpenAI**, **Anthropic**, **Mistral**, **Google Gemini** | An API key and a **Model**                               |
| **Other OpenAI-compatible service**                       | An API key, the **Base URL** and the name of a **Model** |

The **Base URL** is the address the service answers at, up to and without `/chat/completions`. It has to be an `https://` address on the internet. An address on this server or its network, or one that starts with `http://`, for a model you host yourself, can only be entered by the installation admin, see [Roles and security](40-team-roles-and-sign-in.md#roles-and-security).

### Infomaniak

Infomaniak runs open models in Swiss data centres.

1. In the Infomaniak Manager open **AI Tools** and note the number of your product: that is the **Product ID**.
2. Create an **API token** in the Manager with access to AI Tools.
3. Choose **Infomaniak AI Tools** as the service and enter the token and the product ID.
4. Choose a **Model** from the list.

### Choosing a model

For Infomaniak, OpenAI, Anthropic, Mistral and Google Gemini the **Model** field is a list of the models that can read a receipt, that is, the ones that take pictures. It is ordered by price, and one is marked "recommended": the cheapest that answers in a fixed format.

Choosing a model shows:

- its description from the catalog,
- its list price per million tokens and what about a hundred receipts cost (a receipt is counted as 3,000 tokens in and 150 out),
- whether it answers in a fixed format, so the fields arrive reliably,
- whether it works a document through before answering (slower, more careful) or answers directly (fast).

Names, prices and descriptions come from [models.dev](https://models.dev), a public catalog, fetched once a day. Prices are list prices in US dollars and may differ from your own terms with the service. **Another model…** lets you type a name the list does not have. When the catalog cannot be reached, the field is a plain text field; for OpenAI, Anthropic, Mistral and Google Gemini, which have a default model, you can leave it empty to use that one.

### The test

**Test and connect** has the chosen model read an invented sample receipt, exactly as real receipts are read. The connection is stored only when the model answers. Afterwards the card says how it did:

> Tested 19 Nov 2026: read the sample receipt correctly in 3.2 seconds.

or which fields it got wrong, in which case another model may read better. A model that cannot take pictures fails this test and is not stored; the message says what the service answered.

### Changing the model

The card of a connected service has **Change model**. It opens the same list, with the model in use selected. **Test and switch** has the new model read the sample receipt; it replaces the old one only when it answers. The key and the rest of the connection stay as they are.

### What is sent

Only a receipt you chose to read is sent, and only this:

- An image receipt is sent as the image.
- A PDF is sent as its text: the text of its first three pages, cut off after 20,000 characters. A scanned PDF, which has no text, is sent as a picture of its first page.
- Nothing else is sent: no other data of the label goes to the service.

Receipts are billed to your account with the service, per document read. The cross on the card disconnects the service; receipts are then stored unread. Reading runs in the background, so the queue worker has to run, see [Troubleshooting](52-troubleshooting.md#receipts).

> **Note:** Reading PDFs needs the programs `pdftotext` and `pdftoppm` on the server (package `poppler-utils`). Images work without them.

## File storage

This card is shown only to the **admin of the installation**: the account `php artisan royalties:create-user` made first when there was none, or on an older installation the account with the lowest id. The role can be handed to another account with `php artisan royalties:hand-over-installation`, see [Roles and security](40-team-roles-and-sign-in.md#roles-and-security). It decides where the files of every label on the installation go.

While nothing is connected here, the server's `.env` decides, as described in [Configuration](03-configuration.md). The card then shows that connection, marked as coming from the environment file, and offers **Connect a different storage**, which opens the form.

| Choice                         | Meaning                                                                                        |
| ------------------------------ | ---------------------------------------------------------------------------------------------- |
| **In an S3-compatible bucket** | New files go to a bucket: Amazon S3, Hetzner Object Storage, Infomaniak, Backblaze B2, MinIO … |
| **On this server**             | New files go to the server's own disk                                                          |

For a bucket you enter, after choosing **Store new files** → **In an S3-compatible bucket**:

| Field                    | What to enter                                                                                                                           |
| ------------------------ | --------------------------------------------------------------------------------------------------------------------------------------- |
| **Bucket**               | The name of the bucket.                                                                                                                 |
| **Endpoint**             | For every provider other than Amazon, an `https://` address such as `https://fsn1.your-objectstorage.com`. Other addresses are refused. |
| **Region**               | The bucket's region.                                                                                                                    |
| **Access key**           | Required.                                                                                                                               |
| **Secret key**           | Required. Stored encrypted and not shown again.                                                                                         |
| **Path-style addresses** | Tick it for storage that needs it, such as a self-hosted MinIO.                                                                         |

**Test and connect** writes, reads and deletes a small test file in the bucket; a bucket that fails this is not stored. For **On this server** the button reads **Use this server**. The cross on the card hands the decision back to the environment file.

### Direct uploads

With a bucket, the card shows the badge **Direct uploads on** or **Direct uploads off**.

- **Off**: every upload travels to this server first and from there to the bucket. That is limited by what the server accepts in one upload and takes twice the time for a large master.
- **On**: release files, receipts and statement files go from the browser straight to the bucket. The server only hears where the file went, checks it and files it.

A bucket takes files from a web page only when it has been told the page's address. **Allow direct uploads** tells it: the address you are using right now is added to the bucket's rules for cross-origin requests (CORS), next to any rules it already has, for uploading only. An installation reached under several addresses needs this once for each.

Things to know:

- A file lands in the folder `uploads/` of the bucket first and is moved to its place once the browser reports it. What is never reported, such as the file of a form that was not sent, is removed after a day.
- A file sent this way is checked like any other: its type is read off the file itself, and one that is too large or of the wrong type is deleted.
- If the bucket refuses the browser after all, the upload goes through the server as before. Nothing is lost. A file larger than the server takes in one upload is then marked as not taken, with a pointer to **Allow direct uploads**; on many servers that limit is far below the one the upload area names.
- Some storage providers offer no way to set these rules through their API. The button then shows what the provider answered; set the rule in the provider's own console: origin = the address of this installation, method `PUT`, all headers.

### Before changing the storage

Two things to know before changing it:

- The choice applies to **new files**. Files stored before stay where they are. Copy them over on the server with `php artisan royalties:move-files --to=s3` (or `--to=local`); see [Command line](50-command-line.md).
- Pointing at a **different bucket** than the one in use makes the files in the old bucket unreachable until they are copied into the new one. Copy first, switch after.

## Good to know

- Connections belong to one label. In an installation with several labels each enters its own logins and keys.
- All stored secrets are encrypted with the installation's `APP_KEY`. If that key is lost, they have to be entered again.
- A web search login in the server's environment file is used for labels that have none of their own; the card says so.
- Adding another AI service is a small change in the code; see [Extending](51-extending.md).
