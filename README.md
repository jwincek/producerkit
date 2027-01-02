# ProducerKit

Catalog, sales locations, live availability, pickup pre-orders and events for small independent producers — farms, makers and beekeepers. Blocks and Abilities API support.

Single plugin, modular architecture. No build step required.

## Quick Start

1. Clone into `wp-content/plugins/`:
   ```
   git clone https://github.com/jwincek/producerkit.git
   ```
2. Activate in WordPress admin.
3. Go to **ProducerKit** in the sidebar.
4. Click **Load Sample Data** to see the blocks in action with realistic test content.
5. Read [`GETTING-STARTED.md`](GETTING-STARTED.md) for the full walkthrough.

## Requirements

- WordPress 6.9+ (Abilities API, Interactivity API directive SSR)
- PHP 8.1+

## Architecture

```
producerkit/
├── producerkit.php                 # Bootstrap, module loader, block registration
├── includes/
│   ├── admin-assets.php               # Loads each admin screen's script and stylesheet
│   ├── admin-dashboard.php            # Admin dashboard, one function per section
│   ├── default-pages.php              # The page checklist on the dashboard
│   ├── styles.php                     # The site's style, chosen on the dashboard
│   ├── sample-data.php                # Load/remove sample data toggle
│   └── sample-data-markers.php        # Front-end "Sample" badges, admin notices
├── assets/css/
│   ├── shared.css                     # Every color, corner, line and space the blocks use
│   ├── single.css                     # Details on product, source, location, event pages
│   ├── rsvp.css                       # The RSVP form, on a card or an event's own page
│   ├── editor-panels.css              # Spacing of the settings panels beside the editor
│   ├── admin-*.css                    # One per admin screen; admin-print.css for those meant for paper
│   └── styles/                        # One file per style: settings from shared.css, no rules
├── assets/js/
│   ├── store.js                       # Shared Interactivity store (one namespace)
│   ├── interactivity/                 # Feature modules; blocks import these
│   ├── admin-*.js                     # One per admin screen; admin-bar.js for the top bar
│   ├── editor-block-controls.js       # The item picker and placeholders blocks share
│   ├── editor-location.js             # Location CPT sidebar panels
│   ├── editor-product.js              # Product CPT sidebar panels
│   ├── editor-product-grid.js         # Product Grid: a Query Loop variation
│   ├── editor-source.js               # Source CPT sidebar panels
│   └── editor-event.js                # Event CPT sidebar panels
├── modules/
│   ├── core/                          # Always loaded
│   │   ├── bootstrap.php
│   │   └── includes/
│   │       ├── post-types.php         # CPTs: product, source, location, event
│   │       ├── taxonomies.php         # product_type, season, event_type (auto-seeded)
│   │       ├── meta-fields.php        # All post meta (show_in_rest)
│   │       ├── availability-table.php # Custom DB table + CRUD + expiration cron
│   │       ├── payment-parts.php      # One payment, worded for customer and staff
│   │       ├── shop.php               # The price and status to show, shop first
│   │       ├── block-subject.php      # Which product, event or location a block shows
│   │       ├── product-fields.php     # Price and status as a block bindings source
│   │       ├── product-grid.php       # The Product Grid as a template, a page and a pattern
│   │       ├── request-link.php       # A button that goes to the request form, wherever it is
│   │       ├── rest-api.php           # REST routes under producerkit/v1
│   │       ├── abilities.php          # WP 6.9+ Abilities API
│   │       ├── single-content.php     # CPT single page meta display
│   │       ├── single-styles.php      # Front-end styles for single CPTs
│   │       ├── admin-columns.php      # Custom columns for CPT list tables
│   │       └── product-import-export.php # CSV import/export for products
│   ├── producer-profiles/             # Trade vocabulary + optional fields
│   │   ├── bootstrap.php
│   │   ├── includes/
│   │   │   ├── profiles.php           # Registry, lazy per-file loading
│   │   │   ├── taxonomies.php         # Optional material/finish/component
│   │   │   └── admin-settings.php     # Profile picker
│   │   └── profiles/                  # 17 profiles, one file each
│   ├── commissions/                   # Made-to-order requests
│   │   ├── bootstrap.php
│   │   └── includes/
│   │       ├── commissions-table.php  # Table, status machine, lifecycle
│   │       ├── questions.php          # What some types are asked as well
│   │       ├── budgets.php            # Budget ranges, and changing them
│   │       ├── request-files.php      # What customers send: checks, storage, cleanup
│   │       ├── payments.php           # What is owed, asked through a filter
│   │       ├── portfolio.php          # From a finished request to a draft in the catalog
│   │       ├── quote-response.php     # The page a customer's links open
│   │       ├── rest-extensions.php    # Public submit + tokenized decisions
│   │       └── admin-commissions.php  # Request queue + quote form
│   ├── woocommerce/                   # Optional settlement layer
│   │   ├── bootstrap.php              # Gated on the WooCommerce class
│   │   └── includes/
│   │       ├── settlement.php         # Settlement columns on both tables
│   │       ├── checkout.php           # Product + pending order + pay URL
│   │       ├── order-sync.php         # Order paid -> request settled
│   │       ├── payment-view.php       # An order's payment, ready to show
│   │       ├── preorder-payments.php  # Answers for a pre-order
│   │       ├── commission-payments.php # Answers for a commission
│   │       ├── shop-link.php          # A product sold as a WooCommerce product
│   │       ├── editions.php           # Which numbered print went to which order
│   │       ├── admin-editions.php     # Edition fields on products, sizes and orders
│   │       ├── certificates.php       # A certificate to print for each number
│   │       ├── create-product.php     # Drafting that WooCommerce product
│   │       ├── bulk-create.php        # The same for many, from the catalog list
│   │       ├── make-list.php          # What paid shop orders still need made
│   │       └── admin-make-list.php    # The Make List / Print List screen
│   ├── location-status/
│   │   ├── bootstrap.php
│   │   └── includes/
│   │       ├── meta-extensions.php    # seasonal/schedule meta on locations
│   │       ├── rest-extensions.php    # /locations/{id}/status, /locations/{id}/info
│   │       ├── admin-bar.php          # Admin bar quick-toggle
│   │       └── abilities.php          # Abilities to open, close and ask about a location
│   ├── availability-board/
│   │   ├── bootstrap.php
│   │   └── includes/
│   │       ├── rest-extensions.php    # /board endpoint with grouped data
│   │       ├── admin-quick-entry.php  # Batch availability update page
│   │       ├── price-sheet.php        # What's for sale at one place, to print
│   │       └── abilities.php          # Board abilities
│   └── event-manager/
│       ├── bootstrap.php
│       └── includes/
│           ├── meta-extensions.php    # RSVP and billing meta on events
│           ├── rsvp-table.php         # Custom RSVP table + CRUD + rate limiting
│           ├── rest-extensions.php    # Event listing, RSVP endpoints
│           ├── event-page.php         # The RSVP form on an event's own page
│           ├── render-helpers.php     # Shared render functions for event blocks
│           └── abilities.php          # Event abilities
│   └── notifications/
│       ├── bootstrap.php
│       └── includes/
│           └── email-notifications.php # RSVP, open/closed, expiration emails
├── blocks/                            # Flat directory, all blocks
│   ├── product-card/                  # Single product display
│   ├── availability-badge/            # Inline status badge
│   ├── location-info/                 # Location card with payment options
│   ├── open-closed-banner/            # Interactivity API, live polling
│   ├── open-closed-switch/            # Editor-only admin control
│   ├── opening-hours/                 # Weekly schedule grid (semantic table)
│   ├── availability-board/            # Interactivity API, client-side filtering
│   ├── event-list/                    # Interactivity API, inline RSVP
│   ├── event-card/                    # Single event embed with RSVP
│   └── commission-form/               # Public custom-work request
├── languages/
├── GETTING-STARTED.md                 # Walkthrough for farm operators
├── composer.json
├── .editorconfig
└── README.md
```

## Modules

### Core (always active)

The shared data layer. Registers four custom post types (`pkit_product`, `pkit_source`, `pkit_location`, `pkit_event`), three always-on taxonomies with auto-seeded default terms (plus three more the producer profile may switch on), a custom `{prefix}_pkit_availability` table for time-sensitive product status with daily expiration cron, 46 REST routes under `producerkit/v1`, Abilities API abilities for AI/automation discoverability, single CPT page enhancements with structured meta tables, custom admin columns for all CPT list tables, a "Needs Attention" dashboard widget that flags missing content, and CSV import/export for bulk product management.

### Admin menu

Three top-level items, not five, and adjacent — **ProducerKit**, **Catalog**, **Calendar** sit together wherever the parent lands.

Adjacency comes from a `menu_order` filter rather than `menu_position`, because a position cannot deliver it: a plugin that sets none is placed at `++$_wp_last_object_menu`, which starts at 25 — the same range any content plugin would choose — so on a busy site a neighbour drops between two of ours whatever number we pick. The reorder is additive: everything else keeps its relative order, and anything missing (a module switched off) is skipped.
 **Catalog** and **Events** stay top-level because they own taxonomies; **Sources** and **Locations** are nested under **ProducerKit**, because they own none and are configured once rather than worked in daily.

That split is forced by core: `wp-admin/menu.php` skips a post type whose `show_in_menu` is a string, so nesting one drops its "Add New" entry *and* every taxonomy submenu it has. Nesting Catalog would put up to five taxonomies out of reach of the menu entirely.

Both of the obvious names are taken by plugins ProducerKit is likely to sit beside: WooCommerce registers a top-level **Products**, The Events Calendar a top-level **Events**. So the sidebar says **Catalog** and **Calendar** while the content stays Products and Events everywhere the word appears in a sentence. A producer profile can re-word them again — a musician sees *Merch* and *Shows*.

### Producer Profiles

Re-labels the product taxonomies for the trade the site actually practices, and seeds that trade's vocabulary. Seventeen profiles ship: **Farm** (the default), **Bakery**, **Beekeeping**, **Musician**, **Author**, **Comics & Graphic Novels**, **Painting & Drawing**, **Visual Arts Studio**, **Screen Printing**, **Taxidermy**, and seven crafts — Woodworking, Pottery, Jewelry, Metalwork, Fiber Arts, Leather and General.

**General** is the deliberate fallback: all three fields, no vocabulary. A trade whose words we would only be guessing at is better served by a blank slate than by someone else's wrong list.

A profile does two things:

- **Re-labels.** "Material" becomes *Floral Source* for a beekeeper, *Wood Species* for a woodworker, *Clay Body* for a potter. All eleven WordPress labels are derived from one singular/plural pair.
- **Switches on optional fields.** `pkit_material`, `pkit_finish` and `pkit_component` register only for profiles that ask for them, so a farm never sees them. They render on the Product Card block and the single product page, labelled as the viewer's profile names them — core asks which taxonomies count via the `pkit_detail_taxonomies` filter, so with this module off the templates behave exactly as before.

Switching is **additive** — it seeds new terms and never deletes a term or a product, so changing your mind is safe.

**More than one trade on a site** is supported, and the two halves of a profile behave differently:

- **Structure unions.** Which optional fields exist and which vocabulary is seeded are physical facts about the install, so they combine — a farm that also bakes gets both. Seeding only ever inserts, so there is no conflict to resolve.
- **Wording resolves per person.** There is one Material field with one label, and "Wood Species" and "Flour" have no sensible merge. But a label is display, so each admin picks which trade's words *they* read: the grower sees Material, the baker sees Flour, over the same field. Logged-out visitors and anyone who hasn't chosen get the first active profile, so the front end stays deterministic.

Both are set under **ProducerKit → Producer Profile** — the site list needs `manage_options`, the personal choice only `edit_posts`.

Core knows nothing about this module: it exposes filters, chiefly `pkit_taxonomy_names`, `pkit_taxonomy_default_terms` and `pkit_should_seed_terms`, and the module answers them. The last one holds seeding back until somebody has chosen a trade, because a seeded term is never taken away again. Deactivate it and core falls back to its own farm vocabulary unchanged.

### Pre-Orders

Cartless reservations for collection. A visitor picks products and a pickup date, and pays at the counter or through one of the location's payment links.

This module takes no money itself. It asks what a product costs up front through `pkit_preorder_terms`, and where an order's payment stands through `pkit_preorder_payment`, and the WooCommerce module answers. `PreOrder\Payments` is the only thing that reads those answers, so the form, the customer's page, the emails, the orders screen and the harvest list can't disagree. When nothing answers, every order is paid at pickup.

Pickup dates are validated against data other modules already hold — the location's weekly schedule, its season dates, and its blackout dates — so the form cannot offer a day the place is shut. The **Harvest List** aggregates active orders per pickup date into per-product totals: what to have ready, and how much. An order that hasn't paid the money that holds it is counted separately until it does, or until staff confirm it by hand.

Orders hold a customer's name, email and phone, so the Pre-Orders screen, the harvest list and the staff routes and abilities ask for `PreOrder\Orders\manage_cap()`: `edit_others_posts` (Editor) unless the `pkit_preorder_manage_cap` filter says otherwise, as `pkit_commission_manage_cap` and `pkit_rsvp_manage_cap` do for their records. Taking a payment on an order also needs `edit_others_posts`, whatever the filter says.

Shares the request substrate in `Core\Requests` with RSVPs and commissions: salted IP hashing, honeypot, rate limits, token issue, and the hand-off to a spam plugin.

With [Onsite Spam Guard](https://github.com/jwincek/onsite-spam-guard) installed, all three forms carry its hidden fields, and `create_order()`, `add_rsvp()` and Commissions' `create()` each ask it before keeping anything. The rules are the same for all of them:

- **It's asked where things are kept, not in the REST routes,** because anyone can also book or order through the public abilities.
- **It's asked last.** It refuses to see the same message twice in a minute, so anything else wrong has to be found first. Bookings and orders also say which event or products they are for, by number, so that a second one isn't taken for the first sent twice. For bookings that minute is a second, so that somebody can cancel and book again; `add_rsvp()` already refuses the same person twice for one event.
- **The forms are sent as forms.** Its trap box has a different name on every site and is only looked for in `$_POST`, and its script only looks after a real `<form>`.
- **It sees what was typed,** before cleaning, because cleaning takes the links out.

Each form is on its settings page under its own name: `pkit_preorder`, `pkit_rsvp` and `pkit_commission`.

### Commissions

Made-to-order requests, for makers who take custom work. A customer describes something that does not exist yet; the maker quotes a price and an estimated date; the customer accepts or declines from a link in their email.

Kept as its own table rather than folded into pre-orders, because at submission a commission has no pickup date and no product — the point is that the maker will make one — while `pkit_preorders` requires both.

- **Enforced transitions.** `new → quoted → accepted → in_progress → complete`, with `declined` and `cancelled` as terminal branches. Illegal moves are refused, so a stale admin tab cannot revive a decision the customer already made.
- **Two tokens.** A long-lived one lets the customer see their own request; a quote token answers its quote once, within 30 days, so the emailed link cannot be replayed. After that the same link shows where the commission stands, which is what somebody who pressed Back or clicked twice needs to see.
- **Guests, not accounts.** Accept and decline authenticate with the quote token alone, over POST rather than GET, so a link preview or mail-client prefetch cannot accept on the customer's behalf.

- **Spam.** Onsite Spam Guard is asked as described under Pre-Orders. It sees links and file names along with the description.
- **Questions by type.** A product type can have questions of its own, which the form asks once that type is chosen. They come in through `pkit_commission_questions`, from a profile's `asks_about`, keyed by the type's slug; the filter's docblock sets out the shape. A set can also carry its own budget amounts, and say that a material makes no sense for it. `answers` stores each answer with its key and the question as it was asked, so rewording a question or changing trade leaves what somebody said alone. Visual Arts Studio asks about `website`; a type the site doesn't have is never asked about.
- **Budgets are amounts.** `Commissions\Budgets` turns amounts such as 50 and 100 into ranges, and the maker can change them under the request queue (`pkit_commission_budgets`, holding only what differs from the start). A range is stored as the amounts in it, `under-50`, `50-100` or `100-plus`, so an old one can be read whatever is offered now. `pkit_commission_budget_ranges` still has the last word, and is given the type.
- **Files are a stranger's.** `Commissions\Files` takes them only with a request, only from a form that prints its key (the block's `showFiles`), and only as pictures or PDFs by content. They get random names in `uploads/producerkit-requests`, which has an `.htaccess` denying everything, with a rewrite rule for OpenLiteSpeed, which reads nothing else in one; on a server that ignores it, such as nginx, the names are what protects them, so add a rule for that folder. Staff open them through `admin-post.php`, and `to_public()` never says where they are. `pkit_request_file_limits` sets the count, size, total storage and days kept, and `pkit_request_file_types` the kinds.
- **Terms in words.** `scope`, `revisions` and `usage_rights` say what the price covers. A null `revisions` means nothing was said; 0 means none are included.
- **Terms in money.** A quote can ask for part of its price up front. The form takes a percentage or an amount, and `quoted_deposit` stores what it came to, because that is what the customer agrees to. Null means the whole price, and 0 means nothing until the piece is finished.
- **Payments in between.** `Commissions\Stages` reads up to four of them, each a name that says when it is due and an amount, in percent or money as the deposit is. `quoted_stages` stores what they came to. Percentages are rounded as a running total, so that all the payments always make the price. No step of the job says when one is due, so nothing asks for it until the maker does.
- **Taxed, or not.** In a shop that charges tax, each quote has a **Charge sales tax** box, ticked to start with. `charge_tax` keeps the answer. Without it the quote shows the price alone, and the order's line is marked untaxed, and so is the hidden product, so a line the maker adds to an order by hand isn't taxed either. The plugin doesn't say which jobs are taxed: that depends on where the maker sells.

- **Finished work can be shown.** `Commissions\Portfolio` starts a draft in the catalog from a completed request and keeps its ID in `product_id`. The draft gets the type and the material, which came from the maker's own lists, and nothing the customer wrote, sent or paid. The editor says to ask them first for as long as it is unpublished. A profile that sets `'request_is_work' => false` isn't offered the button, because its requests are for more of what it sells, or for its time.

Managed under **ProducerKit → Commissions**: the request queue with a status filter, an inline quote form, and one-click moves along the machine. The **Commission Request Form** block puts the public form on any page — its type and material dropdowns come from your producer profile, so a woodworker's customers pick a Wood Species and a beekeeper's pick a Floral Source with no configuration.

No WooCommerce required. This module takes no money itself. It asks where a payment stands through `pkit_commission_payment`, and the WooCommerce module answers; `Commissions\Payments` is the only thing that reads the answer. Without one, an accepted commission is one the maker arranges payment for directly.

### WooCommerce (optional)

The compatibility layer. Everything else works with no store at all — a pre-order is paid at pickup, a commission is invoiced by the maker — and this module adds the option of settling either one through WooCommerce checkout instead.

It is the one module that starts off. The owner switches it on from the dashboard's Modules table, whether or not WooCommerce was there first. The starting choice is stored in `pkit_disabled_modules` on the first request, before modules load. A site updating from 2.9.1 or earlier keeps the module on if it has already run there with WooCommerce, which `pkit_wc_settlement_db_version` records.

Both request tables gain columns for this, listed in `Settlement\columns()`. They are added only when the module runs, so a site that never installs WooCommerce never grows them. `settlement` defaults to `direct`, so switching the module on never reclassifies an existing request.

- **A commission becomes** a hidden product at the quoted price plus a pending order for what the quote asks for up front, raised as the quote is accepted. The customer goes on to pay it, and is emailed the link. Marking it complete raises a second order for the rest. A deposit still unpaid by then is withdrawn and joins it, so the customer pays once. When a later order is paid the ones before it are completed quietly, which leaves the maker one order to finish when the piece is sent. The link is read from the order each time, never stored, and staff can send it again or mark the commission as paid in person. Hidden, not published — "Dana's walnut bowl, $185" is not something another customer should be able to find and buy.
- **A payment in between is an order of its own**, raised when the maker asks for it, and only once the one before it is out of the way. The parts are named `now`, `stage-1` and so on, and `later`, in that order. How each in between stands is in `stage_payments`, one column for all of them, which `Settlement\change_stage()` writes only if nobody else has since it was read. Finishing the piece withdraws whatever link is out, and asks for everything still owed at once. `pkit_request_stage_settled` fires as each is paid.
- **A pre-order raises an order as it is placed**, when something on it asks for money up front, and the customer is sent straight to WooCommerce's payment page. Paying it confirms the pre-order. The balance can be a second order, raised when staff send a link, or marked as paid in person, which switches that link off.
- **A pre-order is priced** from the catalog. Catalog prices are free text on purpose ("$4/bunch", "market price"), so a line to be charged for that does not parse to a clean number **refuses the whole checkout and names the product** rather than guessing — "2 for $5" reads as 2.00, and charging that would undercharge silently. The pre-order itself still stands, and staff are told why no payment was asked for. A line that is only reserved can have any price at all.
- **What was agreed is what is owed.** The split is stored with the order, so changing a deposit later changes nothing already placed.
- **Payment flows one way.** WooCommerce is the authority on whether money arrived; the request follows. All that is written back to an order is that nobody should pay it any more, or that what it paid for has been collected. A paid commission moves to In Progress through the same transition table everything else uses, so it cannot resurrect a cancelled one. A refund deliberately does *not* cancel the request — that is a human's call.

**Selling a product through the shop.** A pre-order is a reservation for pickup, with no sizes and no shipping. For anything that needs those, a product can point at a published WooCommerce product, stored in `_pkit_shop_product_id`. The shop is then the only place its price is kept: `Core\Shop\price_parts()` is what every price on the site is read through, and it puts the shop's price ahead of the typed one. The product's page gains a **Buy online** button, or "Sold out online".

- **Only what a visitor could already open.** A draft, private, scheduled or password-protected shop product, or a single variation, gives nothing away. The typed price is used instead.
- **A status set by hand wins.** Selling out online shows as "Sold out" only when the product has no current status of its own.
- **Something with sizes can't be pre-ordered**, because a pre-order has nowhere to record which one.
- **Core doesn't know about WooCommerce.** It asks through the `pkit_shop_listing` filter, so another shop can answer. `Core\Shop\NOTHING` lists the parts of an answer.

**Creating the shop product.** `POST producerkit/v1/products/{id}/shop-product` drafts one from the catalog entry and links the two. It is what the **Create shop product** button calls, and it takes the right to add products in WooCommerce as well as to edit the entry.

- **There is no list of usual sizes.** That would be a second place for prices to live. `copy_from` names a shop product to take them from, and the editor suggests the newest one linked from an entry of the same type. With none of that type in the shop, it suggests nothing.
- **What is copied is a list of what may be**, `CreateProduct\COPIED`, not everything with the wrong parts cleared. Another print's picture, download or stock count would reach a customer looking perfectly normal. Where stock is counted, the count starts at 0, except for a limited edition, which starts with all of it.
- **Simple and variable products only.** A subscription or a bundle has parts this knows nothing about.
- **Many at once** is a bulk action on the catalog list. What each is copied from is settled before any are made, or the second would be copied from the first draft. It stops after 15 seconds and says how many are left, because many hosts end a page at 30. An entry with no price and nothing to copy is left out rather than drafted empty.

**Numbering a limited edition.** `_pkit_edition_size` on a WooCommerce product or variation says how many there will be. `{prefix}pkit_edition_numbers` has one row for each number that is gone, and which order line has it.

- **An order holds as many numbers as it holds stock.** WooCommerce keeps that count on each line, in `_reduced_stock`, and `Editions\settle()` makes the numbers match it. Payments, cancellations, restocked refunds and edits are all the same case.
- **The edition belongs to whatever the stock is counted on**: a size with its own count, or the whole product.
- **The table's key stops a number being given out twice.** Two people can pay in the same second and both read No. 12 as free. The second insert is refused, and that order gets No. 13.
- **`order_id` 0 is a number that went some other way.** The maker lists those, and the stock count is set from what is left.
- **Deleting an order keeps its numbers.** The prints were sent. Removing a line from an order frees them.
- **The size is locked by the first sale**, because it is written on that print, and in some US states it is a promise the seller can be held to.
- **Core doesn't know about editions.** A product's page asks for extra rows through the `pkit_product_facts` filter.

**Making what the shop has sold.** The Make List adds up every order that is Processing by product and options, for whoever is making them in batches. It covers all of the shop's physical products, linked to the catalog or not, because leaving one out would mean somebody's order never got made.

- **The count is kept on the order line**, in `_pkit_made`. A refund, an edit or a cancellation changes what is wanted without anything here having to hear about it.
- **Options are read from the order, not the product**, so a size deleted since is still made, and two different inscriptions are two rows.
- **A button carries the lines and the total it was drawn with.** If they no longer match, nothing is saved. That is what stops a second click counting twice, and an order that arrived meanwhile isn't touched.
- **Orders this plugin raised are skipped** by their `_pkit_request`. Those are on the Harvest List and the Commissions screen.
- **The words are the trade's**, through `pkit_make_list_names` and a profile's `make_names`. The page's address is `producerkit-make-list` for everybody.

Loading is gated on the `WooCommerce` class rather than `is_plugin_active()`, which needs an admin include, reads an option that lies on multisite, and would still be true during the request in which WooCommerce is being deactivated.

### Location Status

Real-time open/closed status for the places you open and close yourself: locations of the type Farm Stand or Studio or Workshop (`Locations\OPENED_BY_HAND`). Admin bar toggle, REST endpoints for status changes, and three blocks:
- **Open or Closed Banner** — front-end display with Interactivity API reactive updates and optional polling
- **Open/Closed Switch** — editor-only control panel for toggling status
- **Opening Hours** — semantic `<table>` with today highlighted, `aria-current="date"`

### Availability Board

Live product availability display grouped by product type. REST endpoint aggregates data from the availability table into a grouped structure. Includes:
- **Availability Board** — Interactivity API client-side filtering by status and product type, object-map state with full proxy dependency tracking
- Admin quick-entry page with product thumbnails, price display, "Copy Last Week" for fast updates, and mobile-optimized touch targets

### Event Manager

Farm events with RSVP support. Five-layer RSVP security: honeypot, IP rate limiting (salted SHA-256), duplicate detection, party size cap, atomic cap enforcement via `SELECT FOR UPDATE`.
- **Event List** — Interactivity API, inline RSVP form. Name, party size and an email address, which is what the confirmation and the cancel link need. It's optional unless the event has **Require an Email** on, which `add_rsvp()` checks, so agents and the REST route follow it too (`email_required`)
- **Event Card** — Single event embed with RSVP, cancellation badge
- **An event's own page** has the same form, under its details, with nothing to add. `/#rsvp` on the end of its address goes straight there. It is left out when the event's description already has a card or list with the form, and once the event is over or cancelled

### Notifications

Email notifications to the site admin for key farm events. All notifications are filterable and can be individually suppressed. Listeners for:
- **RSVP added** — guest name, party size, headcount vs cap, "FULL" alert
- **RSVP confirmed** — to the guest, if they left an address: when, where, and a link to cancel
- **RSVP cancelled** — who dropped, updated headcount
- **Location opened or closed** — styled OPEN/CLOSED confirmation with timestamp
- **Availability expired** — daily summary of purged rows

## Admin Screens

A screen says which script and stylesheet it needs where it's added to the menu, with `AdminAssets\style()` and `AdminAssets\script()` from `includes/admin-assets.php`. They're `assets/css/admin-{name}.css` and `assets/js/admin-{name}.js`, and load on that screen only. What the script needs to know, such as translated words and the REST nonce, is passed as settings and found in `window.pkitAdmin[ name ]`. No PHP file prints a `<script>` or `<style>`, and `AdminAssetsTest` fails if one does.

## Editor Experience

### Sidebar Panels

Each CPT has custom sidebar panels using `PluginDocumentSettingPanel` with `useEntityProp`. Give a new panel `className: 'pkit-panel'` and every control in it `__nextHasNoMarginBottom` (and `__next40pxDefaultSize`, where it has one): `assets/css/editor-panels.css` does the spacing, because WordPress 7.2 no longer does. `pkit-panel__row` puts controls side by side without running off the edge, and `pkit-panel__group` is a `fieldset` for controls that share a heading.

**Location** — Location Details (type, address, hours, Venmo, coordinates, open toggle, status message) + Schedule & Season (date pickers, auto-toggle, visual weekly schedule builder)

**Product** — Product Details (price, unit dropdown with custom option, growing notes) + Sources (search and link source posts)

**Event** — Event Details (date/time pickers, location selector, donation link, validation notice) + RSVP Settings (enable, cap slider, label, email needed or not, close toggle) + Event Info (cost note, what to bring, cancelled toggle)

### Admin Columns

**Products** — price (sortable), availability status badge with color coding

**Events** — start date/time (sortable, default sort ascending), location link, RSVP headcount with cap/closed/full indicators, cancelled badge, past event marker

**Locations** — type (sortable), open/closed pill badge, address

## Block Development

All blocks use the **no-build IIFE** pattern for editor scripts — plain JS using `wp.blocks`, `wp.element`, `wp.blockEditor`, and `wp.components`. No webpack, no `@wordpress/scripts`.

Front-end view scripts use the **Interactivity API** (WP 6.5+) where reactivity is needed, loaded as ES modules via `viewScriptModule` in `block.json`.

### What a Block Shows

A block about one product, event or location asks `ProducerKit\Core\BlockSubject\find()` which one, and never reads its ID attribute directly. In order: the item picked in the block's settings, the item whose page or Query Loop entry this is, and for a location, the main one (`Locations\main_id()`). An item that was picked and has since been unpublished shows nothing, because falling back would put a different one in its place.

The block has to list `postId` and `postType` under `usesContext`. In the editor, `assets/js/editor-block-controls.js` applies the same order and supplies the picker, the type menu and the placeholder. `bin/make-block-assets.php` adds it to the dependencies of any block script that uses `window.pkitBlockControls`.

### Product Grid

Not a block of its own: a variation of core's Query Loop (`producerkit/product-grid`), so filtering, ordering, pagination and per-part styling come from core. What core cannot supply is the price and the status, because `core/post-meta` refuses keys that start with an underscore and a status is a table row rather than meta. `modules/core/includes/product-fields.php` registers a block bindings source, `producerkit/product`, with two fields, `price` and `status`. A paragraph or heading bound to one of them prints nothing when the product has no value for it.

The grid is described once, as a block template in `modules/core/includes/product-grid.php`. The editor script is handed that template, and `to_markup()` writes it out as post content for the catalog page and for the section pattern (`producerkit/product-grid-section`). `to_markup()` supplies the HTML for the static blocks it uses, so adding another kind of static block means adding its HTML there.

**Whole picture** (`pkit-whole-picture`) is a block style on `core/post-featured-image`, so the editor already has the switch. Its rules are in `assets/css/whole-picture.css`. A new grid starts with it when `pkit_whole_pictures` returns true, which it does for a profile that sets `'whole_pictures' => true`. `finish_look()` enqueues the file as the picture is drawn, because a block theme draws the page before WordPress starts watching for block styles to load.

The editor preview reads the same values from `pkit_display`, a REST field on `pkit_product` that appears in the `edit` context only.

A new catalog page ends with a button to the request form, and `producerkit/request-button` is the same thing as a pattern. It is core's Button with its `url` bound to `producerkit/request-page`, in `modules/core/includes/request-link.php`. That looks for a published page with the form on it each time the button is drawn, and takes the button out when there isn't one. Only the link is bound, so the words are the owner's to change.

### Page Checklist

`includes/default-pages.php` lists the pages a site could have and creates the ones ticked, as drafts. A page it created carries its key in `_pkit_generated_page`, so it is still recognized after its title, its address or the site's trade changes. `pkit_offered_pages` holds the keys already offered: a page starts ticked only the first time it is possible. A page waiting for something, such as a location or a module, is listed with the reason.

A profile that sets `'from_a_stand' => true` gets a starter home page about today: the open or closed banner and the availability board. Every other profile gets the section above.

### Styles

`includes/styles.php` lists the styles an owner can choose from and keeps the choice in `pkit_style`. A style is a file in `assets/css/styles/` holding one `:root` rule that changes `--pkit-*` settings from `shared.css`. It is printed straight after that file, so it reaches every block, the detail pages, the customer pages and the editor.

To add one, add the file and an entry in `all()`. The dashboard draws its preview from the same file. A style can't set a color, because those come from the theme, and it can't hold rules for one block, because the next block would be missed. If a style needs something no setting covers, add the setting to `shared.css` and use it in every block it applies to. A setting left as `initial` there means each rule keeps its own value, written as the fallback: `var(--pkit-label-case, uppercase)`.

Three settings are numbers that other values are multiplied by, so that one choice reaches every side of a card. `--pkit-box: 0` takes the box away and leaves the line along the top, `--pkit-tag: 0` does the same for small tags, and `--pkit-picture` makes pictures in cards larger. A new card needs `calc(1px * var(--pkit-box))` on its other three borders and the same on its inline padding. If its block takes a background, its class goes in the list in `shared.css` that gives the box back. A new status badge needs a `--_pkit-mark` beside its colors and a place in the list just below that, so that Gallery can draw it as a dot.

### Interactivity API Patterns (WP 6.9)

Lessons learned and patterns established during development:

- **Context for whatever a visitor can change in one block.** `wp_interactivity_state()` is shared by the whole page, so two boards that kept their filters there changed each other. A filter lives in its own block's `data-wp-context`, and an element inside reads it by inheritance. Setting an inherited key writes to the block that declared it.
- **Never declare defaults in `store()` for server-initialized properties.** Client-side defaults overwrite `wp_interactivity_state()` values.
- **Object maps for multi-value filters.** `{ abundant: true, limited: false }` instead of arrays. The proxy tracks individual property flips but not array reassignment.
- **Iterate `allStatuses` array, not `for...in`.** The proxy may not track `for...in` enumeration as a dependency on individual properties.
- **Read ALL properties without `break`.** Early exit skips dependency registration for unread properties.
- **`hidden` loses to any `display` in a stylesheet.** One rule in `assets/css/shared.css` settles it for every element with a `pkit-` class, so give one to anything that is bound to `hidden`.

## Accessibility

All blocks follow WCAG 2.1 AA:
- `<section>`/`<article>` landmarks with `aria-label`
- `screen-reader-text` labels, `aria-live="polite"` on dynamic regions
- `aria-pressed` on toggle buttons, `role="toolbar"` on filter groups
- `role="status"` on badges, `focus-visible` outlines
- Text is always the theme's own color on its own background, or a status badge that passes WCAG AA; `npm run lint:css` rejects a fixed color in a block's stylesheet
- `prefers-reduced-motion: reduce`, `forced-colors: active` for Windows High Contrast
- New-tab warnings on external links
- Honeypot field with `aria-hidden="true"` and `tabindex="-1"`

## REST API Endpoints

All under `producerkit/v1`. 29 custom endpoints plus standard WP REST for each CPT.

### Core
| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| GET | `/availability` | Public | Current availability: one row for each product and place, or one for each product with `location` |
| POST | `/availability` | Editor+ | Upsert a status row |
| DELETE | `/availability/{id}` | Editor+ | Delete a status row |
| GET | `/products/{id}/sources` | Public | Sources linked to a product |
| GET | `/events/{id}/details` | Public | Event + location + products |

### WooCommerce (optional)
| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| POST | `/products/{id}/shop-product` | Can edit the product and add WooCommerce products | Draft its shop product, with an optional `copy_from` |

### Commissions
| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| POST | `/commissions` | Public | Submit a request, with optional `links` (one to a line), `files[]`, and `answers[key]` for a type with questions |
| GET | `/commissions` | Editor+ | List, optionally by status |
| GET | `/commissions/token/{token}` | Token | The customer's own view |
| POST | `/commissions/quote/{token}/accept` | Token | Accept a quote |
| POST | `/commissions/quote/{token}/decline` | Token | Decline a quote |
| POST | `/commissions/{id}/quote` | Editor+ | Send a quote, with an optional `deposit` and `deposit_kind` (`percent` or `fixed`), `stages` (up to four payments in between, each with a `name` and an `amount`), `charge_tax` (true unless you say not), `scope`, `revisions`, `usage_rights` and `maker_note` |
| POST | `/commissions/{id}/status` | Editor+ | Move the status on |
| DELETE | `/commissions/{id}/files` | Editor+ | Delete the files sent with it |
| POST | `/commissions/{id}/product` | Editor+ | Start a draft in the catalog from a finished one, or find the one already started |
| POST | `/commissions/{id}/payment` | Editor+ | Email the payment link, or record payment in person (WooCommerce module) |

The token routes are POST rather than GET so a link preview or a mail client prefetching the URL cannot accept a quote on the customer's behalf.

### Location Status
| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| PATCH | `/locations/{id}/status` | Editor+ | Toggle + set message |
| GET | `/locations/{id}/info` | Public | Everything about one location (polling) |
| GET | `/locations/status` | Public | Whether each place you open and close yourself is open. `/locations` is WordPress's own route for the post type |

### Availability Board
| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| GET | `/board` | Public | Grouped availability data |
| GET | `/board/last-updated` | Public | Cache-bust timestamp |

### Event Manager
| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| GET | `/events/upcoming` | Public | Events on now or still to come |
| GET | `/events/past` | Public | Events that have ended |
| POST | `/events/{id}/rsvp` | Public | Submit RSVP (rate limited) |
| DELETE | `/rsvp/{token}` | Public | Cancel via unique token |
| GET | `/events/{id}/rsvps` | Editor+ | RSVP list for an event |

## Abilities (WP 6.9+)

14 abilities across 5 categories, registered via `wp_register_ability()` behind a `function_exists()` guard so the plugin still loads below WordPress 6.9.

## Admin Tools

### Needs Attention Dashboard

The ProducerKit dashboard shows a "Needs Attention" section that flags content gaps: products without photos or prices, events without start dates, locations without addresses, products with stale availability (over a week old), and products not listed on the board at all. Each item links directly to the relevant admin page. The section disappears when everything is filled in.

### Availability Quick-Entry

The weekly availability update page shows product thumbnails, prices, and a "Copy Last Week" button that pre-fills the form from current availability. Status dropdowns and note inputs have larger touch targets for mobile use. On narrow screens, less-critical columns hide automatically.

### Product Import / Export

CSV import and export under **ProducerKit → Product Import**. Export downloads every published and draft product, for editing and not as a backup: the content, trade fields, shop link and payment settings aren't in it. Import creates or updates products matched by title, handles pipe-separated taxonomy terms, resolves source links by title, and optionally sideloads featured images from URLs. A collapsible format reference documents every column.

Both ask for `ProductIO\manage_cap()`, the product type's `edit_others_posts` (Editor), and each row is checked against the person importing: a product they can't edit is skipped, and without the right to publish a row goes in as pending. On a product that exists, a missing `status` or `excerpt` column changes nothing. One in the trash is not matched, so a row with its title makes a new product.

## Automation

### Availability Expiration Cron

A daily WP-Cron job (`pkit_availability_cleanup`) runs at 3:00 AM and deletes availability rows with an `expires_date` in the past. The board already hides expired rows via date filtering — the cron just cleans up the database. Self-healing: if the cron event is missing (e.g., after a git pull without reactivation), it re-schedules on the next page load.

### Email Notifications

All filterable via `pkit_notify_*` hooks. Recipients default to the site admin email and can be extended via the `pkit_notify_recipients` filter. Individual notifications can be suppressed with `add_filter('pkit_notify_rsvp_added', '__return_false')`.

## Sample Data

The admin dashboard provides a one-click toggle to load 8 products, 2 locations, 3 events, and availability entries, worded for the site's trade. Sample content is tagged with `_pkit_sample_data` meta for clean removal, including any terms it had to create, unless real content has started using them. Front-end shows amber "Sample" badges via `the_title` filter.

## Translations

`languages/producerkit.pot` is committed, so a translator can start from the
repository without a WordPress checkout, and a diff shows which strings a
change added or removed — which is the cheapest way to notice a control that
shipped hard-coded.

Regenerate it whenever user-visible strings change, and after a version bump,
because the version is embedded in the template's `Project-Id-Version` header:

```sh
composer make-pot          # regenerate
composer make-pot:check    # exit 1 if the committed file is stale
```

Both need [wp-cli](https://wp-cli.org). CI runs the check and distinguishes
its two failure modes: strings appearing or vanishing is translation work,
while source references moving because a line shifted is a one-command fix
that loses nothing.

`bin/validate-config.php` separately fails if the template is missing, was
generated for another text domain, or declares a version other than the
plugin's — a stale template still loads and still translates, just without
anything added since, so nothing looks broken until a translator asks where
the new labels went.

## Security

Please report security problems privately. See [SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later