# API reference

Every endpoint of the API, read from the application itself by `php artisan royalties:api-reference`. How to sign in, what the answers look like and how a website or an AI assistant uses the API is in [API and MCP server](53-api-and-mcp.md).

Addresses are relative to `/api/v1`. **Token** is the least access a token needs: *Website*, *Read* or *Read and change*; a *signed address* needs no token and is handed out by another endpoint. Fields are listed as the form of the app checks them; what a field means is in the chapter about the record. A request that leaves out or mistypes a field is answered with status 422 and what is wrong with each field.

## Website

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/website` | Website | The label the token opens, and how much of it is public. |
| `GET` | `/website/artist-files/{artist_file}` | Signed address | A file of an artist the label marked for the website, under a signed address like a cover. A file that is not marked, or no longer, is not sent whatever the address says. Only a picture is shown in place; anything else is a download. |
| `GET` | `/website/artist-files/{artist_file}/{size}.jpg` | Signed address | A smaller copy of a picture among those files. |
| `GET` | `/website/artists` | Website | The artists of the label, by name: those on its roster and those with a public release. "roster=1" narrows them to the roster. |
| `GET` | `/website/artists/{artist}` | Website | One artist, by number or by the address the label gave them, with their profile, their public releases, newest first, and the files the label marked for the website. |
| `GET` | `/website/artists/{artist}/image` | Signed address | The picture of an artist a website shows, one on the roster or with a public release, under a signed address like a cover. |
| `GET` | `/website/releases` | Website | The public releases, newest first. "artist" narrows them to the releases of one artist, "search" to a name or catalog number. "upcoming=1" adds those not announced yet and needs a Read token. |
| `GET` | `/website/releases/{release}` | Website | One public release with its tracks. "upcoming=1" also finds one not announced yet and needs a Read token. |
| `GET` | `/website/releases/{release}/cover-{size}.jpg` | Signed address | The cover of a public release. The address carries a signature in place of a token, so a page can show the image; it stops working when the release is no longer public. The address of one not announced yet says so, and works for an hour. |

## Agreement Templates

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/agreement-templates` | Read | The list of agreement templates, as its page shows it. |
| `POST` | `/agreement-templates` | Read and change | Add an agreement template. Fields: `example`, `reviewed` (accepted), `name` (required, string, max:255), `body` (required, string, max:200000). |
| `PUT` | `/agreement-templates/{agreement_template}` | Read and change | Change an agreement template. Fields: `example`, `reviewed` (accepted), `name` (required, string, max:255), `body` (required, string, max:200000). |
| `DELETE` | `/agreement-templates/{agreement_template}` | Read and change | Delete an agreement template. |

## Agreements

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/agreements` | Read | The list of agreements, as its page shows it. |
| `POST` | `/agreements` | Read and change | Add an agreement. Fields: `name` (required, string, max:255), `agreement_template_id` (required, integer, id of one of the agreement templates), `licensor` (required, one of label, artist), `payee_id` (required, integer, id of one of the payees), `artist_payee_id` (nullable, required_if:licensor,artist, integer, different:payee_id, id of one of the payees), `release_ids` (array), `release_ids.*` (integer, distinct, id of one of the releases), `track_ids` (array), `track_ids.*` (integer), `terms`, `deliverable_items` (array, max:50), `deliverable_items.*` (array:title,kind), `deliverable_items.*.title` (required, string, max:990), `deliverable_items.*.kind` (required, one of AgreementDeliverable::FILE, AgreementDeliverable::METADATA), `intake_id` (nullable, integer, id of one of the release intakes), `terms.*` (nullable, string, max:5000), `terms.share` (nullable, numeric, between:0,100), `terms.publishing_share` (nullable, numeric, between:0,100), `terms.artist_share` (nullable, numeric, between:0,). |
| `GET` | `/agreements/create` | Read | What the form to add an agreement offers. |
| `POST` | `/agreements/filed` | Read and change | File a copy that was signed outside the application, such as an older agreement on paper: dropped as it is, named after its file and matched to a payee when exactly one is named in the file name. Everything else is matched afterwards on the agreement. |
| `GET` | `/agreements/releases/{release}` | Read | A release with its tracks, for the form that chooses what an agreement covers. |
| `GET` | `/agreements/{agreement}` | Read | One agreement, as its page shows it. |
| `PUT` | `/agreements/{agreement}` | Read and change | Change an agreement. Fields: `name` (required, string, max:255), `agreement_template_id` (required, integer, id of one of the agreement templates), `licensor` (required, one of label, artist), `payee_id` (required, integer, id of one of the payees), `artist_payee_id` (nullable, required_if:licensor,artist, integer, different:payee_id, id of one of the payees), `release_ids` (array), `release_ids.*` (integer, distinct, id of one of the releases), `track_ids` (array), `track_ids.*` (integer), `terms`, `deliverable_items` (array, max:50), `deliverable_items.*` (array:title,kind), `deliverable_items.*.title` (required, string, max:990), `deliverable_items.*.kind` (required, one of AgreementDeliverable::FILE, AgreementDeliverable::METADATA), `intake_id` (nullable, integer, id of one of the release intakes), `terms.*` (nullable, string, max:5000), `terms.share` (nullable, numeric, between:0,100), `terms.publishing_share` (nullable, numeric, between:0,100), `terms.artist_share` (nullable, numeric, between:0,). |
| `DELETE` | `/agreements/{agreement}` | Read and change | Delete an agreement. |
| `POST` | `/agreements/{agreement}/contract` | Read and change | Make the contract that pays what was signed: one split for the payee at the agreed share. It is set on the linked tracks, or else on all tracks of the linked release, unless a track already has a contract: income that is accounted for one way is not silently accounted another. |
| `POST` | `/agreements/{agreement}/deliverables/sheet` | Read and change | Ask the payee for the metadata sheet of an agreement that was sent without one. An agreement that names the metadata among what is to be delivered has it from the start. |
| `POST` | `/agreements/{agreement}/deliverables/{deliverable}/accept` | Read and change | Take what was delivered, or mark an item as received that came another way, such as a master sent by email. |
| `POST` | `/agreements/{agreement}/deliverables/{deliverable}/return` | Read and change | Return (agreements). Fields: `returned_note` (required, string, max:2000). |
| `GET` | `/agreements/{agreement}/edit` | Read | What the form to change an agreement offers. |
| `PUT` | `/agreements/{agreement}/match` | Read and change | Say what a filed copy belongs to: its payee and contract, picked from what exists or made new here, and its release and track. Fields: `name` (required, string, max:255), `signed_on` (nullable, date, before_or_equal:today), `payee_id` (nullable, integer, id of one of the payees), `new_payee` (nullable, string, max:255), `contract_id` (nullable, integer, id of one of the contracts), `new_contract` (boolean), `release_ids` (array), `release_ids.*` (integer, distinct, id of one of the releases), `track_ids` (array), `track_ids.*` (integer). |
| `GET` | `/agreements/{agreement}/pdf` | Read | The agreement as a PDF, once it was sent. |
| `POST` | `/agreements/{agreement}/redraft` | Read and change | Draft a withdrawn agreement again: a new draft with the same template, parties, terms and coverage, to be changed and sent anew. |
| `POST` | `/agreements/{agreement}/resend` | Read and change | Ask again those who have not signed yet, with the mail the first request was. |
| `POST` | `/agreements/{agreement}/send` | Read and change | Freeze the text and ask everyone who has an account to sign. |
| `GET` | `/agreements/{agreement}/signed-copy` | Read | Download signed copy (agreements). |
| `POST` | `/agreements/{agreement}/signed-copy` | Read and change | Close an agreement that is out for signature with a copy the parties signed elsewhere, on paper or with another service. Fields: `confirmed` (accepted). |
| `POST` | `/agreements/{agreement}/void` | Read and change | Withdraw an agreement that is out for signature. A signed one stands: ending it is a matter between the parties, not a button. |

## Airplay Findings

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `POST` | `/airplay-findings/{finding}/dismiss` | Read and change | Dismiss (airplay researches). |
| `POST` | `/airplay-findings/{finding}/keep` | Read and change | Keep a finding: as a link of the play it was searched for, or as a new play. |

## Airplay Lists

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `POST` | `/airplay-lists/read` | Read and change | Queue a look at the societies' pages and a reading of the lists they link. The lists are the same for every label, so this reads them for all of them. |

## Airplay Sites

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `PUT` | `/airplay-sites` | Read and change | Enter in the site register what kind of site a domain is, whatever the AI service said before. Findings waiting on a site that is not a radio or mix site go, and none are listed from it again. Fields: `domain` (required, string, max:255). |

## Airplays

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/airplays` | Read | The list of airplays, as its page shows it. |
| `POST` | `/airplays` | Read and change | Add an airplay. Fields: `track_id` (nullable, integer, id of one of the tracks), `track_name` (nullable, required_without:track_id, string, max:255), `artist_name` (nullable, string, max:255), `station` (nullable, string, max:255), `media_type` (nullable, string, max:255), `region` (nullable, string, alpha, size:2), `period_start` (nullable, date), `period_end` (nullable, date, after_or_equal:period_start), `notes` (nullable, string, max:5000). |
| `POST` | `/airplays/research` | Read and change | Queue a research for a group of tracks. Fields: `scope` (required). |
| `PUT` | `/airplays/{airplay}` | Read and change | Change an airplay. Fields: `track_id` (nullable, integer, id of one of the tracks), `track_name` (nullable, required_without:track_id, string, max:255), `artist_name` (nullable, string, max:255), `station` (nullable, string, max:255), `media_type` (nullable, string, max:255), `region` (nullable, string, alpha, size:2), `period_start` (nullable, date), `period_end` (nullable, date, after_or_equal:period_start), `notes` (nullable, string, max:5000). |
| `DELETE` | `/airplays/{airplay}` | Read and change | Delete an airplay. |
| `POST` | `/airplays/{airplay}/links` | Read and change | Store link (airplays). Fields: `url` (required, url:http,https, max:2000), `title` (nullable, string, max:500), `description` (nullable, string, max:2000), `source` (nullable). |
| `DELETE` | `/airplays/{airplay}/links` | Read and change | Destroy link (airplays). Fields: `url` (required, string). |
| `POST` | `/airplays/{airplay}/research` | Read and change | Queue a closer look at one play: the show it was in and what was written about it. |
| `POST` | `/airplays/{airplay}/search` | Read and change | Look the play up on the web. Each call is billed by the search service. Fields: `query` (nullable, string, max:300). |

## Artist Files

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/artist-files/{artist_file}` | Read | Send a file to the browser. An image is shown in place, and in a smaller size with ?size=thumb or ?size=medium; anything else, or any file when ?download=1 is given, is sent as a download. Fields: `size` (nullable, one of a fixed list). |
| `PATCH` | `/artist-files/{artist_file}` | Read and change | Change what a file is, or whether a website may show it. Fields: `kind` (required, one of photo, banner, logo, press_kit, rider, document, video, other), `is_public` (required, boolean). |
| `DELETE` | `/artist-files/{artist_file}` | Read and change | Delete an artist file. |

## Artists

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/artists` | Read | The list of artists, as its page shows it. |
| `POST` | `/artists` | Read and change | Add an artist. Fields: `name` (required, string, max:255), `alias_of_id`, `spotify_id` (nullable, string, max:255), `discogs_search_name` (nullable, string, max:255), `notes` (nullable, string, max:5000), `move_credits` (boolean). |
| `GET` | `/artists/{artist}` | Read | The releases and tracks of one artist, and where the tracks were played. |
| `PUT` | `/artists/{artist}` | Read and change | Change an artist. Fields: `name` (required, string, max:255), `alias_of_id`, `spotify_id` (nullable, string, max:255), `discogs_search_name` (nullable, string, max:255), `notes` (nullable, string, max:5000), `move_credits` (boolean). |
| `DELETE` | `/artists/{artist}` | Read and change | Delete an artist. |
| `POST` | `/artists/{artist}/files` | Read and change | Add an artist file. Fields: `file` (nullable, required_without:upload, file), `kind` (nullable, one of photo, banner, logo, press_kit, rider, document, video, other), `file.uploaded`. |
| `GET` | `/artists/{artist}/image` | Read | One artist image, as its page shows it. |
| `POST` | `/artists/{artist}/image` | Read and change | Store an uploaded picture and remove the one it replaces. Answers with plain text, as the upload field expects. With `artist_file` or `release_file` in place of an upload, a file that is stored already becomes the picture: one of the artist's own files, or the cover of a release the artist is on. The answer then leads back to the page. Fields: `file` (file, max:4096, mimetypes:image/png,image/jpeg,image/webp), `artist_file` (integer), `release_file` (integer). |
| `DELETE` | `/artists/{artist}/image` | Read and change | Delete an artist image. |
| `PUT` | `/artists/{artist}/profile` | Read and change | Save what a website shows about the artist. Fields: `slug` (required, string, max:255), `on_roster` (boolean), `bio` (nullable, string, max:20000), `links` (array, max:50), `links.*.label` (nullable, string, max:255), `links.*.url` (required, string, max:1000, url:https,http), `booking_contact` (nullable, string, max:255), `booking_email` (nullable, email, max:255), `promo_email` (nullable, email, max:255). |

## Calendar

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/calendar` | Read | One month, with the days of the weeks it begins and ends in. Fields: `month` (nullable, date_format:Y-m). |

## Catalog

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/catalog` | Read | The list of catalogs, as its page shows it. |
| `PATCH` | `/catalog/assign` | Read and change | Set or clear the contract of one track. Fields: `id` (required, integer), `contract_id` (nullable, integer). |

## Contracts

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/contracts` | Read | The list of contracts, as its page shows it. |
| `POST` | `/contracts` | Read and change | Add a contract. Fields: `name` (required, string, max:255), `memo` (nullable, string, max:5000), `splits` (array), `splits.*.payee_id` (required, integer, id of one of the payees), `splits.*.ledger_id` (nullable, integer, id of one of the ledgers), `splits.*.territory_id` (nullable, integer, id of one of the territories), `splits.*.percentage` (required, numeric, decimal:0,7, max:100), `children` (array), `children.*.contract_id` (required, integer, distinct, id of one of the contracts), `children.*.weight` (required, numeric, decimal:0,9, max:999999999). |
| `GET` | `/contracts/create` | Read | What the form to add a contract offers. |
| `GET` | `/contracts/{contract}` | Read | One contract: its terms, who is paid what, and where it applies. |
| `PUT` | `/contracts/{contract}` | Read and change | Change a contract. Fields: `name` (required, string, max:255), `memo` (nullable, string, max:5000), `splits` (array), `splits.*.payee_id` (required, integer, id of one of the payees), `splits.*.ledger_id` (nullable, integer, id of one of the ledgers), `splits.*.territory_id` (nullable, integer, id of one of the territories), `splits.*.percentage` (required, numeric, decimal:0,7, max:100), `children` (array), `children.*.contract_id` (required, integer, distinct, id of one of the contracts), `children.*.weight` (required, numeric, decimal:0,9, max:999999999). |
| `DELETE` | `/contracts/{contract}` | Read and change | Delete a contract. |
| `GET` | `/contracts/{contract}/edit` | Read | What the form to change a contract offers. |

## Dashboard

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/dashboard` | Read | Invoke (dashboards). |

## Data Imports

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/data-imports` | Read | The list of data imports, as its page shows it. |
| `POST` | `/data-imports` | Read and change | Add a data import. Fields: `importer` (required), `file` (nullable, required_without:upload, file), `name` (nullable, string, max:255), `default_timestamp` (nullable, date), `replace_timestamp` (boolean), `default_paid_timestamp` (nullable, date), `replace_paid_timestamp` (boolean), `conversion_rate` (nullable, numeric), `skip_duplicates` (boolean), `tags` (nullable, string, max:255). |
| `GET` | `/data-imports/create` | Read | What the form to add a data import offers. |
| `GET` | `/data-imports/template` | Read | Download the empty spreadsheet template. |
| `GET` | `/data-imports/{data_import}` | Read | One data import, as its page shows it. |
| `PUT` | `/data-imports/{data_import}` | Read and change | Rename an import or change its tags. Fields: `name` (required, string, max:255), `tags` (nullable, string, max:255). |
| `DELETE` | `/data-imports/{data_import}` | Read and change | Delete a data import. |
| `POST` | `/data-imports/{data_import}/resolve` | Read and change | Import a file that was held for possible duplicates, with a decision for each of them. Fields: `decisions` (required), `decisions.*` (required). |

## Download Links

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/download-links` | Read | The list of download links, as its page shows it. |
| `POST` | `/download-links` | Read and change | A new link to every release of the label that is out: one without a release date, or with one still ahead, is not handed out. Its ZIPs are packed by the queue, one release after the other. |
| `DELETE` | `/download-links/{download_link}` | Read and change | Stop a link before it expires; its ZIPs are deleted with it. |

## Invoices

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/invoices` | Read | The list of invoices, as its page shows it. |
| `POST` | `/invoices` | Read and change | Record an invoice made outside this app, for the chosen statements. Fields: `number` (nullable, string, max:50), `issued_on` (nullable, date_format:Y-m-d), `paid_on` (nullable, date_format:Y-m-d). |
| `POST` | `/invoices/draft` | Read and change | Create an invoice draft in Lexware Office for the chosen statements, one line each. It is recorded before the request: when Lexware may still have created it, the record stays as failed and keeps its statements off other invoices; a definite refusal removes it. Fields: `contact_id` (required, uuid), `contact_name` (required, string, max:255), `service_from` (required, date_format:Y-m-d), `service_until` (required, date_format:Y-m-d, after_or_equal:service_from), `note` (nullable, string, max:1000). |
| `POST` | `/invoices/link` | Read and change | Link an invoice that exists in Lexware Office to the chosen statements. Fields: `lexware_id` (required, uuid). |
| `POST` | `/invoices/refresh` | Read and change | Read the invoices that are not settled yet from Lexware Office again: number and date once finalized, whether paid and on which day. |
| `PUT` | `/invoices/{invoice}` | Read and change | Change an invoice recorded by hand: its number, date, and the day it was paid. One from Lexware Office is updated from there, unless Lexware is not connected or reported it paid without the day, which only the day can fix. Fields: `number` (nullable, string, max:50), `issued_on` (nullable, date_format:Y-m-d), `paid_on` (required, nullable, date_format:Y-m-d). |
| `DELETE` | `/invoices/{invoice}` | Read and change | Forget an invoice here; its statements count as not invoiced by it any more. Lexware Office keeps its own. |

## Items

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/items` | Read | The list of items, as its page shows it. |
| `PUT` | `/items/assign` | Read and change | Assign several items to one release, as a whole release, and move their transactions along. The track of an item does not follow it to another release; the [Additionals] items stay where they are. Fields: `ids` (required, array, min:1), `ids.*` (integer, id of one of the items), `release_id` (required, integer, id of one of the releases). |
| `PUT` | `/items/{item}` | Read and change | Assign an item to the catalog and move its transactions along. Fields: `release_id` (nullable, integer, id of one of the releases), `track_id` (nullable, integer, id of one of the tracks), `contract_id` (nullable, integer, id of one of the contracts), `territory_id` (nullable, integer, id of one of the territories), `ppd_rate` (nullable, numeric, min:0). |
| `DELETE` | `/items/{item}` | Read and change | Delete an item. |

## Label Branding

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `POST` | `/label-branding/{kind}` | Read and change | Store an uploaded image and remove the one it replaces. Answers with plain text, as the upload field expects. Fields: `file` (required, file, max:4096, mimetypes:image/png,image/jpeg,image/webp). |
| `DELETE` | `/label-branding/{kind}` | Read and change | Delete a label branding. |

## Label Costs

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/label-costs` | Read | The list of label costs, as its page shows it. |
| `POST` | `/label-costs` | Read and change | Book a one-time cost. Fields: `refund` (boolean), `paid_timestamp` (required, date), `receipt_id` (nullable, integer). |
| `POST` | `/label-costs/recurring` | Read and change | Store recurring (label costs). Fields: `interval` (required, one of monthly, quarterly, yearly), `starts_on` (required, date, after:1999-12-31), `ends_on` (nullable, date, after_or_equal:starts_on). |
| `PUT` | `/label-costs/recurring/{recurring_expense}` | Read and change | Change a recurring cost from now on. Payments already booked keep their amounts; the rhythm and start cannot change once any exist. Fields: `ends_on` (nullable, date). |
| `DELETE` | `/label-costs/recurring/{recurring_expense}` | Read and change | Stop a recurring cost. Its booked payments stay in the accounts, unless they are asked to go with it: for a cost that was entered by mistake, or with a wrong amount or start. |
| `PUT` | `/label-costs/{transaction}` | Read and change | Change a booked cost in the dialog it was booked in. Only costs of the label itself: an expense without a release that the label bears alone. Fields: `refund` (boolean), `paid_timestamp` (required, date). |

## Ledgers

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/ledgers` | Read | The list of ledgers, as its page shows it. |
| `POST` | `/ledgers` | Read and change | Add a ledger. Fields: `name` (required, string, max:255), `splits` (nullable, array), `splits.*` (nullable, integer). |
| `PUT` | `/ledgers/{ledger}` | Read and change | Change a ledger. Fields: `name` (required, string, max:255), `splits` (nullable, array), `splits.*` (nullable, integer). |
| `DELETE` | `/ledgers/{ledger}` | Read and change | Delete a ledger. |

## Link Pages

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/link-pages/{link_page}` | Read | What the form to change a link page offers. |
| `PUT` | `/link-pages/{link_page}` | Read and change | Save the page as a whole: its text, its colour and its links in the order they were sent. A link without a platform gets the one its address belongs to. Fields: `name` (nullable, string, max:80), `description` (nullable, string, max:500), `color` (required, string), `entries` (array), `entries.*.url` (required, string, max:1000, url:https,http), `entries.*.platform` (nullable, string). |
| `DELETE` | `/link-pages/{link_page}` | Read and change | Delete a page. Its address opens nothing from then on, and no new page gets the same one. |

## Options

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/options/{records}` | Read | Invoke (options). |

## Payees

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/payees` | Read | The list of payees, as its page shows it. |
| `POST` | `/payees` | Read and change | Add a payee. Fields: `name` (required, string, max:255), `email` (nullable, email, max:255), `tags` (nullable, array), `tags.*` (string, max:50), `notes` (nullable, string, max:5000), `legal_name` (nullable, string, max:255), `address` (nullable, string, max:1000), `country` (nullable, string, size:2, alpha), `vat_id` (nullable, string, max:50). |
| `GET` | `/payees/{payee}` | Read | One payee, as its page shows it. |
| `PUT` | `/payees/{payee}` | Read and change | Change a payee. Fields: `name` (required, string, max:255), `email` (nullable, email, max:255), `tags` (nullable, array), `tags.*` (string, max:50), `notes` (nullable, string, max:5000), `legal_name` (nullable, string, max:255), `address` (nullable, string, max:1000), `country` (nullable, string, size:2, alpha), `vat_id` (nullable, string, max:50). |
| `DELETE` | `/payees/{payee}` | Read and change | Delete a payee. |

## Payouts

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/payouts` | Read | The list of payouts, as its page shows it. |
| `PUT` | `/payouts/{payout}` | Read and change | Correct the date or memo of a payout. The amount stays: delete the payout and book it again to change that. Fields: `paid_on` (required, date, nullable, string, max:1000). |
| `DELETE` | `/payouts/{payout}` | Read and change | Delete a payout. |

## Periods

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/periods` | Read | The list of periods, as its page shows it. |
| `POST` | `/periods` | Read and change | Add a period. Fields: `name` (required, string, max:255), `starts_on` (required, date), `ends_on` (required, date, after_or_equal:starts_on). |
| `POST` | `/periods/due` | Read and change | Create every period that has ended since the latest one, dated and named the way the label's periods are. |
| `POST` | `/periods/publish` | Read and change | Generate and publish the statements of every ended period none of whose statements is published yet, oldest first, so each shows the figures as they are now. A published period is revised on its own page. |
| `GET` | `/periods/{period}` | Read | One period, as its page shows it. |
| `PUT` | `/periods/{period}` | Read and change | Change a period. Fields: `name` (required, string, max:255), `starts_on` (required, date), `ends_on` (required, date, after_or_equal:starts_on). |
| `DELETE` | `/periods/{period}` | Read and change | Delete a period. |
| `GET` | `/periods/{period}/payees/{payee}` | Read | The full earnings breakdown of one payee for the period. |
| `POST` | `/periods/{period}/payouts` | Read and change | Payout (periods). Fields: `payee_id` (required, integer, id of one of the payees), `total` (required, numeric, decimal:0,2), `paid_on` (required, date), `memo` (nullable, string, max:1000). |
| `POST` | `/periods/{period}/payouts/all` | Read and change | Pay every payee what is still to pay in one go, as separate payouts dated and noted the same. A payee settled on a later period is left out. Fields: `paid_on` (required, date, nullable, string, max:1000). |
| `POST` | `/periods/{period}/publish` | Read and change | Publish the newest draft of every payee. Publishing one archives the other statements of its payee, so older drafts must not follow it. |
| `POST` | `/periods/{period}/statements` | Read and change | Generate statements for all payees, or one payee. |
| `POST` | `/periods/{period}/unpublish` | Read and change | Take every current statement of the period back from its payees. They stay as drafts and can be revised or published again. |

## Platform Links

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `POST` | `/platform-links` | Read and change | Add a platform link. |
| `POST` | `/platform-links/detect` | Read and change | Look for the pages of a release and its tracks, or of one track, in the background. |
| `PUT` | `/platform-links/{platform_link}` | Read and change | Change a platform link. |
| `DELETE` | `/platform-links/{platform_link}` | Read and change | Remove a link. One that was found is remembered, so the next search does not bring it back. |

## Play Counts

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/play-counts` | Read | The list of play counts, as its page shows it. |
| `DELETE` | `/play-counts/{batch}` | Read and change | Delete a play count. |

## Profitability

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/profitability` | Read | The list of profitabilities, as its page shows it. |
| `GET` | `/profitability/download` | Read | Stream the table of the report as a CSV. |

## Receipts

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `POST` | `/receipts` | Read and change | Store an uploaded file. It is read by the AI service only when the request asks for it (`read`) and the label has a service connected; otherwise it waits to be booked by hand. The page sends several files one after the other. Fields: `file` (nullable, required_without:upload, file), `read` (nullable, boolean). |
| `GET` | `/receipts/{receipt}` | Read | Show the file to an admin of its label. |
| `PUT` | `/receipts/{receipt}` | Read and change | Attach the receipt to a label cost, or take it off one. Fields: `transaction_id` (nullable, integer). |
| `DELETE` | `/receipts/{receipt}` | Read and change | Delete a receipt. |
| `POST` | `/receipts/{receipt}/read` | Read and change | Have the receipt read by the AI service, on request. |

## Release Files

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/release-files/{release_file}` | Read | Send a file to the browser. Audio and images are streamed in place (with range requests, so the player can seek); anything else, or any file when ?download=1 is given, is sent as a download. An image can be asked for in a smaller size with ?size=thumb or ?size=medium, and audio as its MP3 playback copy with ?stream=1. Fields: `size` (nullable, one of a fixed list). |
| `PATCH` | `/release-files/{release_file}` | Read and change | Change what a file is, or which track an audio file belongs to. Fields: `kind` (required, one of cover, audio, artwork, document, video, other), `track_id` (nullable, integer). |
| `DELETE` | `/release-files/{release_file}` | Read and change | Delete a release file. |
| `POST` | `/release-files/{release_file}/preview` | Read and change | Make the MP3 playback copy of an audio file (again). |

## Release Intakes

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `POST` | `/release-intakes/{intake}/close` | Read and change | Stop asking: the payee no longer sees it, and what was accepted stays. |
| `POST` | `/release-intakes/{intake}/items/{item}/accept` | Read and change | Take what was delivered, or mark an item as received that came another way. A form is accepted once the payee has sent it. |
| `POST` | `/release-intakes/{intake}/items/{item}/return` | Read and change | Return (release intakes). Fields: `returned_note` (required, string, max:2000). |

## Release Metadata

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/release-metadata` | Read | The metadata of every release, or of one, as a CSV sheet with one line per track, or with "format=json" as a file programs read. |

## Releases

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/releases` | Read | The list of releases, as its page shows it. |
| `POST` | `/releases` | Read and change | Add a release. Fields: `name` (required, string, max:255), `artist_id` (nullable, integer, id of one of the artists), `catalog_number` (nullable, string, max:255), `upc` (nullable, string, max:32), `released_on` (nullable, date), `spotify_id` (nullable, string, max:255), `discogs_id` (nullable, string, max:255), `accounts_mechanicals` (boolean), `mechanicals_rate` (nullable, numeric, min:0), `ppd_rate` (nullable, numeric, min:0), `reserves_rate` (nullable, numeric, min:0, max:100), `notes` (nullable, string, max:5000), `status` (one of todo, in_progress, done), `release_type` (nullable, one of album, ep, single, compilation), `version` (nullable, string, max:255), `genre` (nullable, string, max:255), `subgenre` (nullable, string, max:255), `language` (nullable, string, max:8), `explicit` (nullable, one of explicit, clean), `ai_artwork` (nullable, one of none, partly, all), `p_line` (nullable, string, max:255), `c_line` (nullable, string, max:255), `original_released_on` (nullable, date), `preorder_on` (nullable, date), `pressing_quantity` (nullable, integer, min:1, max:10000000), `press_release` (nullable, string, max:100000), `key_facts` (nullable, string, max:20000), `todo` (nullable, string, max:20000), `files_url` (nullable, url:http,https, max:2000), `blocked_services` (nullable, array), `blocked_services.*` (string, max:100), `blocked_territories` (nullable, array), `blocked_territories.*` (string, size:2, alpha:ascii), `artists` (array), `artists.*.artist_id` (required, integer, id of one of the artists), `artists.*.role` (required, one of primary, featuring, remixer, producer, with, versus, meets, presents), `tracks` (array), `tracks.*.id` (nullable, integer, distinct). |
| `GET` | `/releases/create` | Read | What the form to add a release offers. |
| `GET` | `/releases/{release}` | Read | One release, as its page shows it. |
| `PUT` | `/releases/{release}` | Read and change | Change a release. Fields: `name` (required, string, max:255), `artist_id` (nullable, integer, id of one of the artists), `catalog_number` (nullable, string, max:255), `upc` (nullable, string, max:32), `released_on` (nullable, date), `spotify_id` (nullable, string, max:255), `discogs_id` (nullable, string, max:255), `accounts_mechanicals` (boolean), `mechanicals_rate` (nullable, numeric, min:0), `ppd_rate` (nullable, numeric, min:0), `reserves_rate` (nullable, numeric, min:0, max:100), `notes` (nullable, string, max:5000), `status` (one of todo, in_progress, done), `release_type` (nullable, one of album, ep, single, compilation), `version` (nullable, string, max:255), `genre` (nullable, string, max:255), `subgenre` (nullable, string, max:255), `language` (nullable, string, max:8), `explicit` (nullable, one of explicit, clean), `ai_artwork` (nullable, one of none, partly, all), `p_line` (nullable, string, max:255), `c_line` (nullable, string, max:255), `original_released_on` (nullable, date), `preorder_on` (nullable, date), `pressing_quantity` (nullable, integer, min:1, max:10000000), `press_release` (nullable, string, max:100000), `key_facts` (nullable, string, max:20000), `todo` (nullable, string, max:20000), `files_url` (nullable, url:http,https, max:2000), `blocked_services` (nullable, array), `blocked_services.*` (string, max:100), `blocked_territories` (nullable, array), `blocked_territories.*` (string, size:2, alpha:ascii), `artists` (array), `artists.*.artist_id` (required, integer, id of one of the artists), `artists.*.role` (required, one of primary, featuring, remixer, producer, with, versus, meets, presents), `tracks` (array), `tracks.*.id` (nullable, integer, distinct). |
| `DELETE` | `/releases/{release}` | Read and change | Delete a release. |
| `PUT` | `/releases/{release}/ai` | Read and change | Write the AI declarations on the tracks of a release. A declaration left empty is not touched; without "replace" one only fills the tracks that have not declared it yet. Fields: `ai_recording` (nullable, one of none, partly, all), `ai_composition` (nullable, one of none, partly, all), `ai_lyrics` (nullable, one of none, partly, all), `replace` (boolean). |
| `GET` | `/releases/{release}/bandcamp-package` | Read | The cover, one lossless audio file per track and a sheet to copy from, to unpack and add on Bandcamp's album page. |
| `PUT` | `/releases/{release}/contract` | Read and change | Write one contract on the tracks of a release. Without "replace" it only fills the tracks that have none; with it, every track gets it, and no contract clears them all. Fields: `contract_id` (nullable, integer, id of one of the contracts), `replace` (boolean). |
| `POST` | `/releases/{release}/databases/refresh` | Read and change | Read MusicBrainz and Discogs again, after something was corrected there. |
| `GET` | `/releases/{release}/ddex` | Read | One release as a DDEX release message. While the party IDs or something a recipient identifies the release by are missing, the release page says what instead. |
| `GET` | `/releases/{release}/discogs` | Read | The release for Discogs, in the two ways it can get there: a draft the userscript creates with the user's Discogs account, or a sheet to copy into Discogs' form. |
| `GET` | `/releases/{release}/edit` | Read | What the form to change a release offers. |
| `GET` | `/releases/{release}/file-previews` | Read | How far the playback copies of a release's audio files are, for the file table, which asks again while any is still being made. |
| `POST` | `/releases/{release}/files` | Read and change | Add a release file. Fields: `file` (nullable, required_without:upload, file), `kind` (nullable, one of cover, audio, artwork, document, video, other), `track_id` (nullable, integer), `file.uploaded`. |
| `POST` | `/releases/{release}/intakes` | Read and change | Add a release intake. Fields: `payee_id` (required, integer), `note` (nullable, string, max:5000), `asked` (required, array, min:1), `asked.*` (string). |
| `POST` | `/releases/{release}/link-pages` | Read and change | A new page for the release, filled with the pages the release has on platforms, shops first, and tinted in the main colour of its cover. It is public from the moment it is made, at an address only its maker knows. Made as a listening link it also plays the release. |
| `GET` | `/releases/{release}/musicbrainz` | Read | A page that sends the release to MusicBrainz's release editor at once. The user checks the edit and saves it there; MusicBrainz then comes back to musicBrainzAdded(). |
| `GET` | `/releases/{release}/musicbrainz/added` | Read | Keep the link to the release MusicBrainz made, then add the ISRCs of its tracks through MagicISRC, as the release editor cannot. |
| `POST` | `/releases/{release}/musicbrainz/record` | Read and change | What the release page read on MusicBrainz, from the user's browser: the linked release, the one its barcode found, or nothing found. Answered without a page, so the user's own visits go on undisturbed. Fields: `record` (nullable, string, max:4000000). |
| `GET` | `/releases/{release}/package` | Read | Everything needed to deliver one release, as a zip archive. |
| `GET` | `/releases/{release}/subvert-package` | Read | The cover and one audio file per track as the single ZIP file Subvert's uploader takes. When something is missing the release page says what, instead of a download that Subvert would reject. |
| `GET` | `/releases/{release}/zebralution-package` | Read | Zebralution's metadata sheet filled in, the cover, and the WAV masters in the folder and under the names its FTP server asks for. When Zebralution would send the release back, the release page says why instead. |

## Reports

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/reports` | Read | The list of reports, as its page shows it. |
| `GET` | `/reports/csv` | Read | The catalogue of the selection as a CSV, every row of it, with the columns the page shows and the selection as a whole on the last line. |
| `GET` | `/reports/pdf` | Read | The report of the selection as a PDF: of the label, an artist, a release or a track. |
| `GET` | `/reports/shares` | Read | What the payees get of the selection and what of that is still owed to them: for the selection as a whole under `figures`, and for the rows of its catalogue under `rows`, by the `id` of the row. The report itself leaves these empty and its page asks for them here once it is shown; the selection and `by` are given as for the report. |

## Royalty Tools

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/royalty-tools/mechanicals` | Read | The list of mechanicals, as its page shows it. |
| `POST` | `/royalty-tools/mechanicals` | Read and change | Add a mechanicals. |
| `GET` | `/royalty-tools/ppd` | Read | The list of ppds, as its page shows it. |
| `POST` | `/royalty-tools/ppd` | Read and change | Add a ppd. |
| `GET` | `/royalty-tools/reserves` | Read | The list of reserves, as its page shows it. |
| `POST` | `/royalty-tools/reserves` | Read and change | Both lines of a reserve are booked at once: held on one date and given back on the other. Fields: `held_on`, `liquidated_on` (after_or_equal:held_on), `confirm_overlap` (boolean). |
| `GET` | `/royalty-tools/{tool}/rates/{release}` | Read | What the form to change a rates offers. |
| `PUT` | `/royalty-tools/{tool}/rates/{release}` | Read and change | Change a rates. Fields: `rate`, `accounts_mechanicals` (boolean), `tracks` (array), `tracks.*.id` (required, integer, distinct), `tracks.*.rate`, `tracks.*.accounts_mechanicals` (nullable, boolean), `items` (array), `items.*.id` (required, integer, distinct), `items.*.rate`. |

## Settings

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/settings/label` | Read | What the form to change a label settings offers. |
| `PUT` | `/settings/label` | Read and change | Change a label settings. Fields: `name` (required, string, max:255), `currency` (required, string, size:3, alpha), `contact_email` (nullable, email, max:255), `accounts_mechanicals` (boolean), `accounts_ppd` (boolean), `accounts_reserves` (boolean), `hold_until_invoice_paid` (boolean), `mechanicals_usd_rate` (nullable, numeric, decimal:0,10, max:999999), `mechanicals_include_physical` (boolean), `ignore_negative_quantities` (boolean). |
| `PUT` | `/settings/label/imprint` | Read and change | The imprint the label's link pages link to: who is behind them and how they are reached. It is published and refused like the privacy policy. |
| `PUT` | `/settings/label/legal` | Read and change | Who the label is on an agreement and whose signatures it needs. Only admins sign for the label; anyone not ticked stops signing. Fields: `legal_name` (nullable, string, max:255), `legal_form` (nullable), `legal_address` (nullable, string, max:1000), `legal_register` (nullable, string, max:255), `signing_rule` (required, one of all, any), `signatories` (array), `signatories.*` (integer), `self_dealing_exempt` (array), `self_dealing_exempt.*` (integer). |
| `PUT` | `/settings/label/privacy` | Read and change | The privacy policy the label's link pages link to, in the label's own words. Saving it publishes it; saving it empty takes it away. A text that still holds a part of the example nobody has written is refused, so no visitor is shown a policy with gaps in it. |
| `POST` | `/settings/territories` | Read and change | Store territory (label settings). Fields: `name` (required, string, max:255), `countries` (required, array, min:1), `countries.*` (string, size:2, alpha:ascii). |
| `PUT` | `/settings/territories/{territory}` | Read and change | Renaming a territory or changing its countries changes where its splits apply from now on; statements already generated keep their figures. Fields: `name` (required, string, max:255), `countries` (required, array, min:1), `countries.*` (string, size:2, alpha:ascii). |
| `DELETE` | `/settings/territories/{territory}` | Read and change | A territory that splits still refer to stays: without it they would apply worldwide and pay out on every sale. |

## Statements

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/statements` | Read | The list of statements, as its page shows it. |
| `GET` | `/statements/{statement}` | Read | One statement, as its page shows it. |
| `DELETE` | `/statements/{statement}` | Read and change | Delete a statement. |
| `GET` | `/statements/{statement}/download` | Read | Download (statements). |
| `POST` | `/statements/{statement}/publish` | Read and change | Publish or unpublish a statement in the payee portal. |

## Tracks

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/tracks` | Read | The list of tracks, as its page shows it. |
| `PUT` | `/tracks/registered` | Read and change | Mark several tracks as registered for neighbouring rights on one day, or as not registered. Fields: `ids` (required, array, min:1, max:500), `ids.*` (integer, id of one of the tracks), `registered_on` (nullable, date). |
| `GET` | `/tracks/{track}` | Read | Everything known about one track: where it belongs, what it earned and where it was played. |
| `PUT` | `/tracks/{track}` | Read and change | Change a track. Fields: `isrc` (nullable, string, max:16), `aliases` (array), `aliases.*` (string, max:255), `release_id` (nullable, integer), `accounts_mechanicals` (nullable, boolean), `mechanicals_rate` (nullable, numeric, min:0), `ppd_rate` (nullable, numeric, min:0), `disc_number` (nullable, integer, min:1, max:99), `genre` (nullable, string, max:255), `language` (nullable, string, max:8), `explicit` (nullable, one of explicit, clean), `ai_recording` (nullable, one of none, partly, all), `ai_composition` (nullable, one of none, partly, all), `ai_lyrics` (nullable, one of none, partly, all), `registered_on` (nullable, date), `bpm` (nullable, numeric, decimal:0,2, min:20, max:400), `musical_key` (nullable, string, max:20), `preview_start` (nullable, integer, min:0, max:36000), `p_line` (nullable, string, max:255), `lyrics` (nullable, string, max:50000), `credits` (nullable, array:composers,lyricists,producers,remixers,publishers), `credits.*` (array), `credits.*.*` (string, max:255), `artists` (array), `artists.*.artist_id` (required, integer, id of one of the artists), `artists.*.role` (required, one of primary, featuring, remixer, producer, with, versus, meets, presents). |
| `DELETE` | `/tracks/{track}` | Read and change | Delete a track. |
| `GET` | `/tracks/{track}/fields` | Read | The long texts of a track that its list leaves out, for the dialog that opens on one. |

## Transactions

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `GET` | `/transactions` | Read | The list of transactions, as its page shows it. Fields: `search` (nullable, string, max:255), `type` (nullable, string), `retailer` (nullable, string, max:255). |
| `POST` | `/transactions` | Read and change | Add a transaction. Fields: `type` (required, one of income, expense, transfer), `timestamp` (required, date), `paid_timestamp` (required, nullable, date), `total` (required, numeric, decimal:0,15, between:-999999999999,999999999999, min:0), `refund` (boolean), `currency` (required, string, size:3, alpha), `conversion_rate` (nullable, numeric, decimal:0,10, min:0.0000000001, max:9999999999), `quantity` (nullable, numeric, decimal:0,8, between:-999999999999,999999999999), `price` (nullable, numeric, decimal:0,15, between:-999999999999,999999999999), `release_id` (nullable, integer, id of one of the releases), `track_id` (nullable, integer, id of one of the tracks), `contract_id` (nullable, integer, id of one of the contracts), `payee_id` (nullable, required_if:type,transfer, integer, id of one of the payees), `ledger_id` (nullable, integer, id of one of the ledgers), `category` (nullable, string, max:255), `format` (nullable, string, max:255), `region` (nullable, string, size:2, alpha), `retailer` (nullable, string, max:255), `provider` (nullable, string, max:255), `external_id` (nullable, string, max:255), `source` (nullable, string, max:255), `memo` (nullable, string, max:1000), `published` (boolean), `billable` (boolean), `recoupable` (boolean). |
| `GET` | `/transactions/create` | Read | What the form to add a transaction offers. |
| `PUT` | `/transactions/{transaction}` | Read and change | Change a transaction. Fields: `type` (required, one of income, expense, transfer), `timestamp` (required, date), `paid_timestamp` (required, nullable, date), `total` (required, numeric, decimal:0,15, between:-999999999999,999999999999, min:0), `refund` (boolean), `currency` (required, string, size:3, alpha), `conversion_rate` (nullable, numeric, decimal:0,10, min:0.0000000001, max:9999999999), `quantity` (nullable, numeric, decimal:0,8, between:-999999999999,999999999999), `price` (nullable, numeric, decimal:0,15, between:-999999999999,999999999999), `release_id` (nullable, integer, id of one of the releases), `track_id` (nullable, integer, id of one of the tracks), `contract_id` (nullable, integer, id of one of the contracts), `payee_id` (nullable, required_if:type,transfer, integer, id of one of the payees), `ledger_id` (nullable, integer, id of one of the ledgers), `category` (nullable, string, max:255), `format` (nullable, string, max:255), `region` (nullable, string, size:2, alpha), `retailer` (nullable, string, max:255), `provider` (nullable, string, max:255), `external_id` (nullable, string, max:255), `source` (nullable, string, max:255), `memo` (nullable, string, max:1000), `published` (boolean), `billable` (boolean), `recoupable` (boolean). |
| `DELETE` | `/transactions/{transaction}` | Read and change | Delete a transaction. |
| `GET` | `/transactions/{transaction}/edit` | Read | What the form to change a transaction offers. |

## Uploads

| Method | Address | Token | What it does |
| --- | --- | --- | --- |
| `POST` | `/uploads/sign` | Read and change | Tell the browser where to send a file itself. Without a bucket the address is null and the file is posted to this server as before. Fields: `name` (required, string, max:255). |
