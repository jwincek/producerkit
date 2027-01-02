# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- **Quotes in more than two payments.** Between what's due up front and what's
  due at the end, a quote can ask for up to four more, each with a name that
  says when: half to start, a quarter **When the design is approved**, and a
  quarter when it's finished. Press **Add a payment in between** on the quote,
  and **Email payment link** when it's time to ask for the next one. The
  customer sees the whole list before accepting, and what is paid and what is
  left afterwards. Finish early, and everything still owed is asked for
  together. The next long job is offered the same names and percentages. It
  works without WooCommerce too, where the list is what you both agreed.
- **Questions for a website project.** In the Visual Arts Studio trade, somebody
  who chooses **Website** on the request form is also asked which pages they
  need designed, whether it's new or a redesign, the address of the site they
  have now, who will build it, and what they have already. They aren't asked
  for a medium. The answers are on the request, in the email about it, and on
  the customer's own page. Other types have the same form as before. Another
  trade, or another plugin, can give its own types questions.
- **Your own budget choices.** Type the amounts below the list of requests, and
  the choices on the form follow. Websites have their own, which start higher.
  A budget chosen before a change still reads as it did.
- **Studio or Workshop, a new type of location.** You open and close it
  yourself, as you would a Farm Stand, so it gets a button in the top bar. New
  locations start as one, unless your trade sells from a stand.

### Fixed

- **Sizes and prices are copied only from the same type.** When nothing of a
  product's type was in the shop yet, **Create shop product** suggested the
  newest product of any type, so a print could be offered a bag's colors and
  straps. **Create shop products** went ahead and copied them. Now nothing is
  suggested, you can still choose one yourself, and a product made in bulk gets
  its own price and says so.
- **Forms and filters work in every theme.** In a theme without WordPress's own
  menu block, RSVPs, pre-orders, the filters on the Event List and the
  Availability Board, and the banner's updates did nothing at all. They relied
  on that menu to load something they need, and now ask for it themselves.
- **One payment, one order.** Asking for the same payment twice at the same
  moment, from two tabs or by two people, made two WooCommerce orders. Both
  could be paid, and the request knew about only one, so a customer could pay
  the other and still be shown as owing. Now only the first is kept, and both
  people get its link. The same goes for a payment taken in person, a
  cancellation, or a piece marked complete while a link is being made: no
  second way to pay is left behind.
- **A new payment link no longer unlinks a piece from its request.** After
  adding a finished commission to the portfolio, sending a new link for the
  balance made the request forget which piece it was, and offer to add it
  again.
- **The button that opens and closes a place works.** The ones in the top bar
  did nothing when pressed, the red and green dots beside them never showed,
  and phones didn't get them at all. All of that now works. If the site can't
  save a change, the button, the message box beside it and the Open/Closed
  Switch block say so. The block used to announce that the place was closed
  instead.
- A location saved without choosing its type gets its button in the top bar.
- **Every event is on the Events list.** The list sorts by date, and left out
  any event without one, so a draft begun with only a title couldn't be found
  again. They now come first. Products without a price and locations without a
  type no longer vanish when you sort by those columns either.
- The RSVPs screen lists events latest first, as it was meant to, and includes
  those without a date.
- **You can cancel a guest's RSVP.** The Cancel button on the RSVPs screen has
  never worked. It only said "Could not cancel that."
- The editor's preview of an event shows the Donate / Pay button visitors see.
- Someone who may not edit a location no longer gets an empty "Edit Location"
  button for it on the dashboard and in the top bar.
- **Products sort by price, not by spelling.** "$120" came before "$45". The
  column now goes by what each price comes to, and by the shop's price for a
  product sold there, which is the one it shows.
- The printed sheet of what's for sale opens on your own place. It used to open
  on the first in the alphabet, which could be a shop that had none of it. It
  also no longer shows the title of any other post whose number is put in its
  address.
- **Search engines are told the right price for a product over $999.** "$1,200"
  was described as $1.00, "2 for $5" as $2.00 and "$.50" as $50.00. What
  customers saw and paid was always right.
- **Every screen agrees on whether a place is open.** A location's own page,
  the list of locations, the dashboard and the `list-locations` ability looked
  only at the switch. For a place that opens by its schedule, they said
  "Closed" beside a banner saying "Open Now". When a schedule or season
  overrules the button, it now says that too.
- **The status banner refreshes itself.** Its option to check every minute
  never worked. It also keeps the site's language now, and no longer promises
  a next opening while out of season.
- **Only the newest word on a product counts.** After a status changed, the old
  one was still used in places. The dashboard counted the product twice, and
  kept calling it a week out of date. The `/availability` route and the
  `get-availability` ability gave both answers. A location's page and "Where to
  find it" could offer what had sold out that day, and a sold-out piece with no
  price could still be ordered by skipping the form.
- A draft with a status no longer hides the dashboard's note about a published
  product that isn't on the availability board.
- Pre-orders that are ready but not picked up are counted as still to collect
  when you switch modules on and off.
- Opening hours follow the time format under **Settings → General**, as event
  times already did.
- A location's type is written as the editor writes it, and can be translated.
  Its page and the list of locations showed the stored word instead, such as
  "On-farm". The Location Info block's preview never showed the type at all.

### Changed

- **The request form asks for the type of project**, or commission, inquiry or
  special order, in your trade's own word. It said "Product Type".
- **The Fresh Sheet is now the Price Sheet, and suits every trade.** It listed
  only what was marked available that day, which is how a stand works. A maker
  who prices a piece once and sells it until it's gone had a nearly empty page.
  Unless you sell from a stand, it now also lists everything with a price that
  hasn't sold, by title under each type. A shop's sheet still lists only what
  is marked available there. Prices now line up down the right-hand side, with
  "Limited" and your quantity note beside the name, and every printed page has
  a margin. The screen is at `producerkit-price-sheet`, and its styles begin
  with `pkit-price-sheet`.
- **"Stand" is now "location", or the place's own name.** Most trades don't
  have a stand. The top bar says "Mark as closed" under each place's name, and
  Farm Stand stays as a type of location. The saved names changed with it, and
  nothing carries the old ones over, so a page that uses one of these blocks
  needs it added again:

  | Before | Now |
  |---|---|
  | Stand Hours Schedule, `producerkit/stand-hours-schedule` | Opening Hours, `producerkit/opening-hours` |
  | Stand Status Banner, `producerkit/stand-status-banner` | Open or Closed Banner, `producerkit/open-closed-banner` |
  | Stand Quick Toggle, `producerkit/stand-toggle` | Open/Closed Switch, `producerkit/open-closed-switch` |
  | Stand Status module, `stand-status` | Location Status module, `location-status` |
  | `/stand/{id}/status`, `/stand/{id}/info` | `/locations/{id}/status`, `/locations/{id}/info` |
  | `/stands` | `/locations/status` |
  | `toggle-stand-status`, `get-stand-info` abilities | `set-location-status`, `get-location-info` |
  | `pkit_stand_status_changed` action | `pkit_location_status_changed` |
  | `pkit_notify_stand_status_changed` filter | `pkit_notify_location_status_changed` |

- The scripts and styles of ProducerKit's own screens are files, loaded only
  where they're used, instead of being printed into the page. The messages on
  the Update Availability screen can now be translated.
- Tested with WooCommerce 11.4 and PHP 8.6. Every change is now checked
  against the real WooCommerce, versions 8.2 and 11.4, on WordPress 6.9 and
  7.2, and on PHP 8.1 and 8.6.

### Removed

- `PATCH /locations/{id}/toggle`. It opened or closed a place without saving
  the time or a message, or telling anyone. Use `/locations/{id}/status`.

## [2.12.0] - 2027-01-01

### Security

- **Only Editors and above see pre-orders.** The Pre-Orders screen, the
  harvest list, and the routes and abilities behind them asked only for
  `edit_posts`, which Contributors and Authors have, so they could read each
  customer's name, email and phone. They now ask for `edit_others_posts`, as
  requests and guest lists already did. A site can change it with the
  `pkit_preorder_manage_cap` filter. Taking a payment on an order still needs
  Editor either way.
- **Only Editors and above import and export products.** The Product Import
  screen also asked only for `edit_posts`. A Contributor could use it to publish
  products, change ones that weren't theirs, and download everybody's drafts.
  Each row is now checked as well: a product you can't edit is skipped, and
  someone who can't publish sends it for review.

### Added

- **Whole picture**, a look for the photos in the Product Grid. The grid crops
  every photo to a square, which cuts the edges off artwork. With this one you
  see all of each picture in its own shape, and the names and prices under a
  row still line up. On a phone, where each picture has a row to itself, it
  takes its own height. Visual Arts Studio, Painting & Drawing, Comics, Screen
  Printing and Author start with it on new pages, sections and grids. Every
  other trade starts with squares. To change a grid you already have, click any
  photo in it and choose **Whole picture** or **Default** under **Styles**. It
  works on any Featured Image block. A plugin can set the starting look with
  `pkit_whole_pictures`.
- **Add to Portfolio**, beside a completed request. It starts a draft with the
  type and material filled in, ready for your pictures. The customer's name,
  what they wrote, their files and the price are left out, and the editor
  reminds you to ask them before you publish. The button uses your trade's word,
  such as "Add to Mounts". Farms, bakeries, beekeepers, musicians and authors
  don't see it, because their requests are for more of what they sell, or for
  their time.
- **A button from your portfolio to your request form**, saying what your trade
  says, such as "Start a project". It is at the end of a new catalog page, and
  there is a pattern for a page you already have. It finds the page your form
  is on, and isn't shown until that page is published.
- **Gallery**, a third style for the whole site. It draws no boxes: each card
  has a thin line above it and starts at the edge of the page. Pictures in
  cards are larger, there is more space round everything, and a status such as
  "Sold out" is a colored dot and plain words. A block you have given a
  background or border of its own keeps its box. Choose it on the dashboard,
  under **Style**. Standard and Professional look as they did.

### Fixed

- **An import changes only what's in the spreadsheet.** A sheet with no `status`
  column published every draft and private product it matched, and one with no
  `excerpt` column cleared that text. Both are now left as they are. "Draft"
  with a capital letter published too, and so did any word the import didn't
  know. Capitals no longer matter, and an unknown word leaves a product as it
  is, or saves a new one as a draft, and tells you.
- **An import doesn't bring back deleted products.** A row with the same title as
  one in the trash restored it. It now makes a new product.
- **The pre-order form offers only what's for sale.** A finished commission or
  a picture with no price was listed like anything else, and could be ordered.
  Something with no price is now left out, unless it's marked available,
  limited or abundant. An order sent straight to the site is refused too, with
  the code `not_for_sale`. A price in words, such as "market price", still
  counts as a price.
- **What sold out today is off the pre-order form today.** An "available" from
  an earlier week stayed in force there. The form now goes by the newest entry
  for the place orders are collected from, so a shop that runs out doesn't take
  something off your own form. The **Update Availability** screen had it the
  other way round, and could show an old "sold out" as current.
- **Samples are marked in words.** "(Sample)" was added to a title as a small
  colored label, which came out as code wherever a title is printed as plain
  text: **Where to find it** on a product's page, the Fresh Sheet, pre-order
  and RSVP pages, and emails.
- The welcome message and the guide called choosing a trade "one dropdown". It
  is a list to tick, and you can tick more than one.
- **Pages with a form open properly in languages read from the right.** The
  hidden fields that catch bots made the page 10,000 pixels wide, so it opened
  on an empty part of it. The hours and the stand banner line up on the correct
  side there too.
- In Windows high contrast mode, today's row in Stand Hours was unreadable.
- On Location Info and the Product Card, a link kept the theme's color when the
  block had a background and text color of its own, and could vanish into it.
- The export screen called its file a backup. It leaves out a product's full
  description, the fields your trade adds, the shop link and the pre-order
  payment settings, and the screen now says so. It also counts the drafts that
  are in the file, and the guide no longer mentions a template to download.

## [2.11.0] - 2026-12-31

### Security

- **A password keeps the details in too.** WordPress hides the words of a
  password-protected product, event, location or source. The price, times and
  address stayed on its page, in the page's data for search engines, in the
  events list, the board, the pre-order form, and in the answers the site gives
  to apps and AI agents. They now stay in until the password is given, and
  nobody can RSVP to or order something they can't open. The title still shows
  in WordPress's own lists, as it does for any post. A password on a repeating
  event is now on each of its dates.

### Added

- **Limited editions, numbered for you.** WooCommerce can count fifty prints
  down to none, but it can't say that this order's is No. 12 of 50. Say how many
  there are, under **Inventory** or on one size under **Variations**, and each
  one sold gets the next number. The buyer sees it on their order and in their
  email, and you see it on the order and the Make List. The product's page says
  how many there are.

  Each size can be an edition of its own, or one edition can cover every size.
  Numbers sold in person, given away or kept back go under **Numbers already
  gone**, and the shop passes over them. If a buyer asks for a particular number,
  change it on their order.

  Cancel an order, or restock a refund, and its number goes to the next buyer.
  Refund without restocking and the number stays used, because the print is
  still out there. The size of an edition can't change once one has sold.

- **Certificates of authenticity** for numbered prints, one page each, from the
  order or the Make List. They state the picture, your name, the number, the
  medium, the size and paper, and any other editions of the same picture, with
  lines for your signature, the year it was made and the date.

- **Create a product's shop product with one button.** Somebody with forty
  prints in the same three sizes had to type the sizes and prices into
  WooCommerce forty times. In the **Online Shop** panel, press **Create shop
  product** and it is drafted for you, with the name, picture and text from the
  page you are on, and linked to it.

  Sizes, prices, weights and shipping are copied from a shop product you have
  already set up. The newest one of the same product type is suggested, and you
  can choose another. With none chosen, it starts with the price you typed.

  It is always a draft, so nothing is on sale until you have looked at it.
  Stock counts, sale prices, SKUs, pictures of each size and files to download
  are not copied, because they are about the other product.

  To do many at once, tick them in your catalog list and choose **Create shop
  products** under **Bulk actions**. Each is copied from the newest shop product
  of its own type, so prints are copied from a print and cards from a set of
  cards. A new **Online shop** column shows which ones are in the shop already.

- **A list of what paid shop orders need made.** WooCommerce shows one order at
  a time, so finding out how many 11×14s on cotton rag to print meant opening
  each one. **ProducerKit → Make List** adds them up by product, size and
  whatever else the customer chose. It is the **Print List** if you are a visual
  arts studio, a comics maker or a screen printer.

  Mark a batch as made, or part of one, and the oldest orders are filled first.
  Marked things move to a second table until you complete the order in
  WooCommerce, with the orders that are ready to send listed above it. If one is
  spoiled, put it back on the list from there. The order's own screen says how
  much of each line is made.

  Refunds, downloads, and orders raised for a pre-order or a commission are left
  out, and orders on hold for payment are mentioned but not counted. Something
  you never make to order, such as an original, can be left off for good. Needs
  WooCommerce Settlement switched on.

- **A style for the whole site.** Under **Style** on the ProducerKit dashboard,
  choose between the standard look and **Professional**: square corners, thin
  lines and closer spacing. A small preview shows each. It covers every block,
  the pages for products, events, sources and locations, and the ones customers
  open to answer a quote or look up an order. Colors and fonts are still your
  theme's, and whatever you set on a single block still wins.

  For themes, `assets/css/shared.css` has new settings for spacing, heading
  lines, small labels and asides: `--pkit-space`, `--pkit-rule`,
  `--pkit-label-case`, `--pkit-label-spacing`, `--pkit-label-weight` and
  `--pkit-note-style`.

- **Links and files with a request.** Somebody who wants a logo has one already,
  and somebody who wants a poster has a photo. The Request Form now has a box
  for links, and can take files: switch on **Let them send files** in the
  block's settings. The starter page for a visual arts studio or a screen
  printer has it on.

  A request can bring up to five files of 10 MB each, or less if your server
  says so: JPG, PNG, GIF, WEBP and PDF. They are checked by what is in them, not
  by their names. They stay out of the Media Library, in a private folder, and
  open from your requests screen for people who can see requests. They are
  deleted 90 days after the request is finished or goes quiet, or when you press
  **Delete files**. The words and links stay.

  For developers, `pkit_request_file_limits` changes the numbers and
  `pkit_request_file_types` the kinds.

- **What a quote covers.** Under **What the price covers**, a quote can list
  what is included, how many rounds of changes, how the work can be used, and a
  note. The customer reads them in the email and again before accepting, and
  both of you can look them up afterwards. The next quote starts with the same
  rounds and the same words about use.

- **An RSVP form on the event's own page.** The page said how many were coming and
  had nowhere to say you were. The form is there whenever RSVPs are on, with
  nothing to set up, until the event is over or cancelled. Add `#rsvp` to the
  page's address to send somebody straight to it.

- **An email box on the RSVP form.** Guests who left an address were always meant
  to get a confirmation, with a link to cancel, but the form never asked for one.
  It is optional, and the page says where the confirmation went. A mistyped
  address is sent back to be fixed. The email now also says where the event is
  and links to its page.

- **Require an email for an event.** The box is optional, because a headcount
  doesn't need one. Where places are limited, a guest who can't be reached and
  can't cancel is a seat that stays taken, so there is a switch for it under
  **RSVP Settings**, off until you turn it on.

- **Quotes without sales tax.** Every quote paid for through WooCommerce was taxed
  at the shop's standard rate. Not every job is taxed, so in a shop that charges
  tax each quote now has a **Charge sales tax** box. Untick it and the customer
  pays exactly what the quote says, deposit and balance alike. It is ticked to
  start with, for every quote, and it can also be set through the REST API or by
  an AI agent.

### Changed

- Every box on the RSVP form has its name above it. The party size was a bare "1".

- The pages customers open from an email, for a quote, a pre-order or a booking,
  set out their details in two columns with lines between, like a product's page.
  They used to be a plain indented list.

- Your requests screen shows the whole of what somebody asked for. It used to
  stop after forty words.

### Fixed

- A summary WordPress makes from a page's words no longer runs on into the
  details below them, such as "Cost $10".

- **Bots that fell for Onsite Spam Guard's trap got through the Request Form.**
  That plugin hides a box for bots to fill in, and the form was sent in a way it
  could not read. Its check on mouse and keyboard activity, if you had switched
  it on, was always sent blank too. Both work now.

- **Pre-orders and RSVPs have the same protection.** Onsite Spam Guard was never
  asked about pre-orders, and its trap was missing from both forms. Bookings and
  orders sent by AI agents, which nobody has to sign in to make, went round it
  completely. All of them are checked now.

- **Booking a second event straight after the first works.** With Onsite Spam
  Guard installed, it was refused as the same message sent twice. So was booking
  again after cancelling.

- **Pages customers open from an email look like the rest of your site.** In a
  block theme they had a bare header of their own, and "proudly powered by
  WordPress" underneath. They now have your theme's header, menu and footer, line
  up with your other pages, and name themselves in the browser's tab.

- **Pages customers open from an email are never kept by a page cache.** LiteSpeed
  Cache and others could go on showing a quote as unanswered after it had been
  accepted.

- Small print on the booking and pre-order pages was too faint to read easily in
  some color schemes. It now uses the page's own text color.

- The Availability Board's smallest buttons are big enough to tap.

- A Product Card says a status once. A piece available in two places said
  "Available Available".

- **View event in admin** works in the email you get about a new RSVP. It had an
  empty link whenever the guest was not logged in, which is nearly always. The
  link in the email about expired availability works too.

- Emails to your customers end with your site's address. They used to say "This
  is an automated notification from the ProducerKit plugin".

- An event with one guest says "1 person coming", not "1 people coming".

- An event that runs for weeks is confirmed with both its dates. The guest used
  to see only its first evening.

- An event's own **RSVP button** wording is shown. The button always said "I'm
  coming!", whatever you had typed.

- **A request that was sent back can be sent again at once.** Anything wrong with
  it is found before Onsite Spam Guard sees it. That plugin turns away the same
  message twice in a minute, so somebody who fixed a wrong date was told they
  were repeating themselves.

- **The Request Form says thank you.** It hid its own message along with the
  form, so a customer who had just sent a request saw an empty page.

- Quoting again keeps your note to the customer. The note could only be set
  through the REST API or an AI agent, and the next quote sent from the requests
  screen wiped it.

- **The settings beside an event, location, product or source fit.** On WordPress
  7.2 they ran into each other, and the time an event starts went off the side.
  A location's closing times and the buttons that remove a day went off it on
  every version, and the days were too narrow to read. Each day now takes two
  lines, and everything is evenly spaced.

- Screen readers can tell the settings in those panels apart. A start date and an
  end date were both read out as "Date", and only the first day in a schedule had
  any labels.

- The Stand Hours Schedule has the line around it that it was meant to have.

- Quoted prices and deposits have their currency sign on a site without
  WooCommerce. A customer was offered a piece for "90.00". It is a dollar sign
  unless you change it with the `pkit_currency_symbol` filter, which until now
  only changed your requests screen.
  Its rounded corners were cutting it off.

## [2.10.0] - 2026-12-31

### Security

- Unpublished things stay unpublished. Anybody counting through IDs could read
  a draft event in full and the availability of a product that isn't out yet.
  An event also gave away the name and address of its location when that
  location was a draft, private or password-protected; it now shows no location
  until you publish it.

### Added

- A **Visual Arts Studio** producer profile, for one person working across
  photography, prints, illustration and graphic design. Painting, Comics and
  Screen Printing each cover one of those trades, but choosing all three merged
  their vocabularies, so a list of media offered Ring-Spun Cotton beside Oil.
  Its fields are Medium, Surface and Edition, products are Works in a
  Portfolio, and a made-to-order request is a Project.

- **Product Grid**, for a portfolio or catalog page: every product in a grid of
  photos, with a title, price and status for each. The Availability Board shows
  only what has a current status, so finished commissions and anything not for
  sale had nowhere to appear. The grid is a variation of WordPress's own Query
  Loop, so it can be filtered, reordered and restyled like one, and a product
  with no price or status leaves that line out.

- Price and status can be placed in any Query Loop or product template, as a
  block bindings source called "Product details".

- **Choose your pages.** The **Generate Default Pages** button made every page
  at once, and had no page for the Product Grid. The dashboard now has a
  checklist instead: tick the pages you want, and they are created as drafts. A
  page that isn't possible yet says why, such as a module being switched off.

  There is a new page for your whole catalog, named in your trade's words, such
  as **Portfolio** or **Merch**. The starter home page shows your newest work.
  If you are a farm, bakery or beekeeper it still leads with whether you're
  open and what you have this week.

- **A section for a page you already have.** Insert the pattern named after your
  catalog, such as **Portfolio section**, for a heading, your six newest
  products and a link to the rest.

- **Sell a product through WooCommerce.** Pre-orders are for pickup, with no
  sizes and no shipping, so there was no way to sell a print by post. Set it up
  as a WooCommerce product, then choose it in the new **Online Shop** panel
  when editing the product in ProducerKit. Its page gets a **Buy online**
  button, and the shop's price, such as "$45.00 – $120.00", is shown wherever
  the product is. The typed price is kept as a fallback.

  When it sells out in the shop, its page says so. A product you haven't given
  an availability status yourself is also marked "Sold out" in the Product Grid
  and on its card. A shop product that isn't published, or has a password,
  shows nothing.

  A product with sizes is left off the pre-order form, which can't ask for one.
  Needs the WooCommerce Settlement module switched on.

- **Exhibitions, and anything else that runs for days.** A show stays under
  Upcoming until it closes, where it used to move to Past Events the moment it
  opened. Its card gives both dates, such as "January 9 – February 6", and its
  page gives the full start and end. Choose the closing day as the event's end
  date.

  An event with no end stays under Upcoming until midnight, not just until it
  starts. A party that ends after midnight still counts as one evening.

- **Quotes can ask for a deposit.** Say how much you want up front with each
  quote, as a percentage of the price or an amount: half, all of it, or
  nothing. The quote, its page and its emails tell the customer what is due now
  and what is due when the piece is finished. The form starts from the
  percentage you used last, or from the full price if you never have. A revised
  quote starts from the one before it.

  With WooCommerce Settlement switched on, accepting asks for the deposit.
  Pressing **Complete** asks for the rest, and the email saying the piece is
  finished has the link. You can also send that link sooner, or take the money
  in person. If you finish a piece before its deposit is paid, the customer is
  asked for the full price once, not twice. Without WooCommerce the customer is
  told the same terms, and you collect the money yourself.

- **Blocks know which page they're on.** The Product Card, Availability Badge,
  Event Card and location blocks showed visitors nothing until you picked an
  item for each one. Left alone, they now show the product, event or location
  whose page they are on. Lay out one product template, or one Query Loop, and
  it works for everything in it. A block that can't tell what to show says so in
  the editor.

- **Location blocks find your place by themselves.** With nothing picked, the
  Location Info, Stand Status Banner, Stand Hours Schedule, Stand Quick Toggle
  and Pre-Order Form use your main location: the first one you added that isn't
  a retailer. Pick one in the block's settings to show another. The pages
  ProducerKit creates no longer have a location fixed in them.

- **An Event List of one type**, such as an Exhibitions page without the
  workshops, and an Availability Board of one product type. Choose it in the
  block's settings. A type includes the ones under it on the board.

- **Pre-orders show what has been paid.** The Pre-Orders screen has a Payment
  column with two buttons: **Email payment link**, and **Paid in person**, which
  also switches off any link already sent. The customer's order page, their
  emails and WooCommerce's receipt say what they have paid and what is left.
  You get an email when somebody cancels an order they had paid for.

### Changed

- Event times follow the time format in **Settings → General**. They were
  always shown as "7:00 PM", whatever the site used. An event in another year
  now shows the year on its card.

- The editor previews of the Event List and Event Card word dates and times as
  the page does.

- **WooCommerce Settlement starts off.** The readme always said it did, but it
  was on, so a new site with no store opened with a notice about WooCommerce
  not being active. To take payment through WooCommerce, press **Switch on**
  beside it in the **Modules** table on the ProducerKit dashboard. The table
  now says what it does while it's off.

  A site where it has already run with WooCommerce keeps it on, and so does one
  where you have used the module switches and left it on. A site that has never
  had WooCommerce active alongside ProducerKit gets it switched off, so if you
  add a store later, switch it on then.

- Pre-order emails can be translated, and write dates the way your site does.

- **Every block takes its colors from your theme.** They had their own: dark
  text, white cards, a green RSVP button and blue payment links. On a dark
  theme much of the Availability Board, the headings above your events, the
  Location Info and the prices on the pre-order form could hardly be seen.

  Text is now your theme's text color, cards sit on your theme's background,
  borders are a fainter version of the text, and buttons are your theme's
  buttons. It works the same inside a colored section, and the color settings
  on a block still win. Status badges such as "Sold out" keep their own colors.

  On a light theme you will notice lighter borders on the Product Card and
  Location Info, secondary text that is no longer gray, and outlines in place
  of tinted boxes.

- **Payment options** on the Location Info and Stand Status Banner has its real
  name. The setting said Venmo, and always covered every kind of payment link.
  If you had switched it off, switch it off again after updating.

- Wording is in American spelling throughout: Jewelry's own description said
  "jewellery", and a painter was given the term Watercolour. Terms already on
  your site keep their spelling, and a new one may be added beside them. A
  beekeeper's Enquiry is now an Inquiry.

- If you had changed which statuses an Availability Board starts with, choose
  them again after updating. They are saved in a new way.

- The Event List's filter buttons are the types in that list. They were every
  type you had ever used, so some of them emptied the page.

- The pre-order form always says where to collect from, once you have published
  a location.

### Fixed

- **The Event List's filters work.** Pressing one highlighted the button and hid
  nothing. A heading such as "Past Events" now goes too when nothing under it
  matches.

- Two Availability Boards or Event Lists on one page keep their own filters.
  Using one changed the other, and both counted the same items.

- A product with two types is found by either one on the Availability Board, and
  an event with two types by either one in the Event List. Only the first
  counted.

- In the editor, the Availability Board's filters look the way they do on the
  page. They were a line of plain text.

- The messages shown when there are no events, or nothing available, can be
  translated.

- Choosing a product, event or location for a block is no longer limited to the
  first hundred.

- The Availability Board shows which filters are on. A ticked box was white on
  white, an unticked one had no outline, and the chosen type was a solid shape
  that hid its own name.

- The Availability Badge block has its colors when it's the only block on a
  page. They were in the stylesheets of other blocks.

- "Open Now" on the Stand Status Banner, the RSVP button and the "Today" label
  in the opening hours were too pale to read easily. The banner's green or red
  border shows; it was always drawn in the text color.

- A payment QR code keeps its white margin on a dark theme, so a phone can
  still scan it.

- In Windows high-contrast mode, several of the Availability Board's buttons
  were black on black.

- **Pages you deleted or renamed are left alone.** The button that created
  pages looked for them by address. It made a deleted page again, and a second
  copy of one whose address you had changed, or whose name had changed with
  your trade. ProducerKit now remembers which page is which.

- The **Pre-orders** page isn't offered while its form would be blank, such as
  when everything is sold out, or sold in sizes in your online shop.

- **A customer who accepts a quote is asked to pay.** With WooCommerce
  Settlement switched on, accepting raised a WooCommerce order, but its payment
  link appeared only on your Commissions screen, and vanished after a week. The
  customer was told you would be in touch. Now the quote says beforehand what
  accepting will cost, accepting goes on to the payment page, and the customer
  gets the link by email. Paying still moves the request to In progress.

  The Commissions screen shows whether each one is paid. **Email payment link**
  sends the link again, for as long as it's owed, and **Paid in person** records
  the money and switches the link off. If the link couldn't be made, or was
  cancelled in WooCommerce, the same button makes another. Cancelling a request
  switches its link off too, and refunds nothing.

- An answer you record yourself, for somebody who said yes on the phone, raises
  the payment as well. The customer isn't emailed until you press the button.

- The link in a quote email keeps working once the quote has an answer, and
  shows where things stand. It used to say it was no longer valid, even to
  somebody who had only pressed Back or clicked Accept twice.

- Two clicks on Accept can no longer raise two orders.

- The commission emails can be translated, use your trade's own word, write
  dates and prices the way your site does, and give the type, material and
  budget in words. A budget used to arrive as "100-200".

- An AI agent that sent a quote, or listed requests, got an error if a request
  had no deadline. The quote had gone out all the same.

- A percentage deposit is worked out to the nearest cent every time. 30% of
  $1.55 came to 46 cents, not 47.

- **Deposits and payment up front on pre-orders are really collected.** A
  product could be set to take either, and nobody was ever asked to pay: no
  WooCommerce order was raised, and the confirmation said "Payment is at
  pickup." The form now says what each product costs up front, and goes on to
  WooCommerce's payment page. Paying confirms the order, and an unpaid one stays
  off the harvest list unless you confirm it yourself.

  It needs the WooCommerce Settlement module, an online payment method other
  than cash on delivery, and one clear price. Without them the pre-order is
  still taken, and you are told why payment wasn't asked for.

- A balance link cancelled in WooCommerce can be replaced. The plugin refused
  to make another, and told you to cancel the one you had just cancelled.

- Something reserved at "market price" no longer stops a deposit being taken on
  another item in the same order.

- **Every event saved in the editor has its page back.** Visitors got a "Page not
  found" for all of them, and each event card links there. The editor stores an
  empty "repeats" value, which was taken to mean a repeating series, and a
  series has no page of its own.

- A repeating event is no longer listed twice on its first date.

- A new site no longer starts out as a farm. Produce, Bread, Pizza Night and
  the four seasons were added on activation, before anybody had been asked what
  they make, and choosing another trade never removes a term. An artist's
  public request form offered "Produce". Terms are now added once you choose a
  trade, or say you're a farm. Turning the plugin off and on again also added a
  farm's terms, whatever the trade, and no longer does.

  Terms already on your site are left alone. If you have some that aren't
  yours, delete them under **Catalog**; they only come back if that trade is
  ticked.

- A default term you delete stays deleted. Every admin page used to put back
  any that were missing, so a potter who doesn't make mugs couldn't take "Mug"
  off the request form, and a term given a new name and slug got its old self
  back beside it. Each default term is now offered once. If you change your
  mind, add the term again under **Catalog**.

- The Producer Profile screen no longer arrives with Farm ticked. Ticking your
  own trade and saving gave you a farm as well, with the farm's words winning.
  Saving Farm on its own is also remembered now, so the "What do you make?"
  prompt stops. Saving with nothing ticked asks you to pick a trade, where it
  used to say "Saved."

- Sample content fits the trade it is shown to. Names already did, but the
  notes, event descriptions, address and payment methods were still a farm's,
  so a potter's Open Studio promised wood-fired pizza and a mug was "Nice big
  heads". A farm keeps the original content, and two of its events have their
  own titles back.

- The sample farm stand can be opened again. Its season was written as May to
  December 2026, so it has been shut since. The visual artist's sample
  exhibition is on now and runs for weeks.

- Removing sample data also removes the terms the samples created, unless you
  have used, renamed or nested something under them.

- A source's page now lists the products that use it. The "Used in" line was
  written but never appeared, because it searched for the IDs in a format the
  plugin doesn't store them in. Only published products without a password are
  listed.

- Dates and times are right outside UTC. A pickup on January 15 was shown to a
  customer in New York as January 14, and doors opening at 6:30 PM were listed
  as 1:30 PM. The same went for the event time on a guest's RSVP page and in
  their confirmation email.

- The first RSVP from each connection came back with the wrong ID, one
  belonging to an unrelated row in the options table. It now has its own. An
  RSVP's date is also stored in UTC, not on the database server's clock.

- Asking for availability by location, through the REST API or the "Get Current
  Availability" ability, returned every location's. It now filters.

- The Product Card, Availability Board, Event List and Event Card previews work
  in the editor on a site with plain permalinks.

- The availability badge on a product's page has its padding back.

- The empty Fresh Sheet pointed to a "Farm Stand" menu, which is now called
  ProducerKit.

- An event that is over no longer takes RSVPs.

- Choosing an end date for an event without a time used to save midnight at the
  start of that day. It now means the end of the day, and neither the page nor
  the card shows a time you didn't choose. The editor also warns you when an
  event's end isn't after its start.

## [2.9.1] - 2026-09-30

### Security

- A product that isn't published no longer has its sources revealed. The
  public product-sources route, and the matching ability an AI assistant can
  call, answered for any product ID — so the sources behind a draft, private,
  scheduled or password-protected product could be read by anyone counting
  through IDs. Both now answer only for published products, and give the same
  empty reply for everything else, so they don't reveal what exists either.

- The product CSV export can no longer carry a spreadsheet formula. It wrote
  product titles, excerpts, notes and term names straight into cells, and any
  user who can edit products controls those — so a title beginning with `=`
  would run as a formula when an administrator opened the export. Such cells
  are now escaped, as the RSVP export already did. Importing the file reverses
  exactly that escape, so a real product called "-40° Frozen Berries" survives
  the round trip unchanged.

### Fixed

- An unsupported PHP version now explains itself instead of taking the site
  down. WordPress only checks a plugin's "Requires PHP" when you activate it
  from the admin — replace the files in place, as an FTP upload or a host-level
  sync does, and nothing checks anything. The plugin uses PHP 8 syntax, so on an
  older version the next request was a fatal parse error naming a file most
  people have never heard of.

  It now stops before loading anything and says which version it needs, which
  one the site is running, and that the content is safe. It also points at the
  usual cause: a host whose control panel reports one version while the web
  server serves another, or a per-domain setting that was never changed.

- The availability board no longer ignores a correction. If a product was
  "abundant" last week and you marked it sold out today, the board kept
  showing it as abundant: it chose each product's status by best news rather
  than by most recent. Today's statement now wins, everywhere.

- A board on a shop's page lists what that shop carries, not everything you
  make. Products marked "available everywhere I sell" belong on your own
  stand's board and not on a retailer's — #53 fixed that for one part of the
  plugin, and the board was still using the old rule.

- At your own stand, a product marked "available everywhere I sell" no longer
  disappears from the availability badge, the availability API, or what an AI
  assistant is told when it asks.

- Availability statuses are now translated. "Sold out", "Abundant" and the
  rest were built from their internal names, so on a site in another language
  every availability badge stayed in English — on the board, the product card,
  the badge block, the product page, and in the admin. A translated version
  existed and only the Fresh Sheet used it.

- The help text at the top of a location's Payment Options panel can now be
  translated.

- CSV exports and imports no longer raise a PHP 8.4 deprecation, which with
  display errors on was printed into the downloaded file ahead of the data.

- An AI assistant can now ask how many commission requests are waiting, or
  list them, without passing anything. Both abilities refused a call with no
  arguments — the most natural way to ask — while every other read-only
  ability accepted one.

- Deleting the plugin now cleans up everything it stored. Four things were
  never removed: two internal version markers, the list of parts you switched
  off, and the producer name on each user's profile. The uninstaller was also
  deleting a setting under a name the plugin has never used, and it left
  behind WordPress's cached hierarchy for product types, seasons and event
  types. The version markers and those caches now always go. The switched-off list and the producer names go with
  the rest of your data when you have asked for it to be deleted on uninstall.
  Pages generated from the dashboard are kept either way, since you may have
  edited them.

- Deleting the plugin with your data now removes its terms as well: product
  types, seasons, event types, and a profile's materials, finishes and
  components. Every uninstall since 2.2.0 left them all behind. WordPress
  refuses to delete a term from a taxonomy that isn't registered, and a plugin
  being uninstalled isn't loaded to register it.

## [2.9.0] - 2026-09-13

### Added

- **Copy from another location** in a location's Payment Options. With three
  stands you no longer fill the same list in three times — pick a location that
  already has payment options and its list is copied in as a starting point,
  then edited freely.

  A copy, not a link: the two do not stay in step afterwards. What a farm stand
  takes and what a market booth takes genuinely differ, which is why payment
  options live per location rather than site-wide, and anything that kept them
  synchronised would undo that.

  Offered only while the location you are editing has nothing set and another
  one does, so it never appears where it would overwrite work in progress.



- Optional modules can be switched off from the dashboard: **Pre-Orders**,
  **Commissions**, **Notifications** and **WooCommerce Settlement**. A farm
  that takes neither pre-orders nor made-to-order requests can put those
  screens away.

  Each says what it is holding before you switch it off — "3 orders, 2 still to
  collect", "1 published page uses its block, and would render nothing there" —
  and asks for confirmation only when something would actually be affected.
  Nothing is ever deleted, and switching a module back on restores everything.

  Only these four. The rest are either required or the plugin makes little
  sense without them, and Producer Profiles in particular is a vocabulary
  switch rather than a feature: turning it off would revert every word on a
  pottery site to a farm's.

  A site with its own `pkit_active_modules` filter still wins over the setting,
  so code beats a click and the filter stays the documented extension point.

### Changed

- The plugin's admin files are now loaded on every request rather than only in
  the admin, and gated on their hooks instead. Nothing behaves differently —
  every hook in them was already admin-only — but they were invisible to the
  test suite while loaded behind `is_admin()`, which is how a dashboard nobody
  could click to and a sample-data removal that deleted more than sample data
  both shipped. Costs about 100KB on a front-end request.

## [2.8.0] - 2026-09-11

### Added

- A **Getting Started** page in the dashboard, under ProducerKit — written in
  your trade's words. A beekeeper is told to set up their home yard and fill in
  an Apiary; a potter, their studio and a Clay Supplier. The guide is authored
  once and rendered twice: with a farm's words into the repository's
  GETTING-STARTED.md, and live in the dashboard against whatever trade the site
  chose.

  Until now the guide shipped nowhere at all — `.distignore` excluded it, so
  the only people who could read it were those browsing the source. Everyone
  who installed the plugin got none.

### Changed

- The availability board's filters now say what kind of control they are.
  Status is an include-set and is drawn and announced as a set of checkboxes;
  product type and trade fields are choose-one and are radio groups with
  arrow-key movement. They used to be the same button carrying the same
  `aria-pressed`, sitting two inches apart and doing opposite things — so
  clicking "Abundant" hid the abundant items.

  Above them, the board now states the view in a sentence: "Showing 6 of 8
  items, hiding Sold out, Bread only", with each constraint carrying its own
  dismiss. The controls themselves fold away behind a Filter button, so the
  more explicit markup costs no room until someone wants it. Each status
  carries its count, and an excluded one is struck through rather than only
  faded, so the state survives greyscale.

  Clear everything returns the board to the default the producer configured
  rather than switching every status on.

### Fixed

- The guide's source template no longer ships. It is rendered into the plugin
  at build time, so the 17KB Markdown original was dead weight in the zip. The
  build now fails if it, or anything else dev-only, reaches the output.

- Blocks now register in the editor on a site that has no other block plugin
  installed. They never did. Each block's `editorScript` was registered with an
  empty dependency list, so the script could run before `wp-blocks` existed —
  and on a clean WordPress it always did, so every one of the eleven blocks
  failed to register and none appeared in the inserter. On a development site
  with Gutenberg or WooCommerce present, something else loads `wp-blocks`
  first and the problem is invisible, which is why it survived to 2.7.0.

  The same empty list also meant WordPress never set up the blocks' script
  translations: core only does that when `wp-i18n` is among the declared
  dependencies, so all 189 translatable strings in the block editor scripts
  stayed English on every site, not just a clean one.

  `bin/make-block-assets.php` now generates the dependency file each block
  needs, derived from the globals its script actually uses.
  `bin/validate-config.php` re-derives them and fails the build if any is
  missing or stale, and the test suite asserts what core ends up registering
  rather than what is on disk.



- The board's item count stayed in English after the first filter change. It
  is a script module, and those do not get their strings from
  `wp_set_script_translations()` — the sentence is now translated through
  WordPress 7.0's script-module translations, with real plural rules rather
  than an English guess at them. The count also accounts for trade-field
  filters, which it previously ignored while claiming to be a total.

## [2.7.0] - 2026-09-10

### Added

- A **Generate Default Pages** button on the dashboard. This plugin registers
  no archive pages — the blocks are the listing, which is what makes them
  configurable — so a fresh install has nothing to navigate to and nothing
  says the pages are yours to build. This builds them: a home starter, Visit,
  your events page, pre-orders and made-to-order requests, with the blocks
  already pointed at your own location.

  Titles follow your trade, from vocabulary the profiles already carry — a
  musician gets "Shows" and "Bookings" where a farm gets "Calendar" and
  "Special Orders".

  Pages are created as **drafts**, never overwrite a page you already have,
  and leave your menu and front page alone. Re-running fills gaps rather than
  duplicating. A page is only offered when it would render something: Visit
  waits until you have a location, and pre-orders until you have a product.

### Changed

- "Sharing the booth" can now link. Paste the other producer's web address
  after their name — "The bakery next door https://example.com" — and the
  event page shows their name as a link to their own site. A name on its own
  still renders as plain text, and nothing already stored changes.

  This is the field that carries the whole answer for two producers who keep
  separate sites and occasionally share a stall: each site's availability board
  is right about its own goods and silent about the other's, so the event is
  where a visitor finds out.

### Fixed

- QR codes now render in released builds. They never have. `.distignore`
  excluded `vendor`, and because rsync matches an unanchored pattern against
  every path segment, that took `assets/js/vendor/` with it — where the bundled
  QR library lives. The wrapper script shipped, the library did not, and
  `pkit-qr.js` returns quietly when its global is missing, so the payment QR on
  the Fresh Sheet and the Location Info block simply drew nothing, with no error
  anywhere. Affected every release up to 2.6.0.

  The build now also checks that every asset the plugin hands to
  `plugins_url()` is present in the output, so a `.distignore` rule matching
  more than it means to fails the build instead of shipping a silently broken
  feature.

## [2.6.0] - 2026-09-10

### Added

- Attribution when two businesses share one install. A product or event now
  carries a byline naming the producer who published it — "Grown by" on the
  lettuce, "Baked by" on the loaf, each followed by the business name — on
  the single pages, on the product card, in its accessible label, and as
  `brand` in the product's structured data.

  Built on `post_author` rather than a new `pkit_producer` taxonomy. Two
  businesses sharing a site are two WordPress users, every post already
  records which one saved it, and reassignment is a control WordPress ships.
  A taxonomy would have been a frozen identifier duplicating a relationship
  the database already stores. The four post types now declare `author`
  support, which is what makes the existing column visible and reassignable.

  The wording comes from the profile of whoever **published** the post, not
  whoever is reading it. Every other vocabulary filter resolves per reader and
  falls back to the first active profile — correct for admin labelling, and
  wrong here: on a farm-and-bakery site it would have labelled the bread
  "Grown by". Events take one neutral word regardless of trade, since nobody
  grows a Pizza Night.

  Nothing renders on a single-producer site, which is most of them. The
  threshold is derived from whether published content actually spans more than
  one author, rather than from a setting — the same instinct as the
  availability board building its filter rows from what is on the board.

  Set the name on your own user profile; the field is labelled for your trade
  ("Bakery name", "Artist or band name") and falls back to your display name
  if left empty. Structured data does **not** take that fallback: a search
  engine is told a real brand or nothing, never that honey was made by "admin".

  Deliberately not included: producer archives, filtering by producer, and
  separate storefronts. Those are a different product, and possibly two
  WordPress installs. See #23.



- Sample data now matches the trade you chose. Choosing a profile already
  seeded that trade's vocabulary; the sample content did not follow, so
  somebody who picked Beekeeping at the first-run prompt and then clicked the
  toggle to see what the plugin does got eight farm products and a Pizza
  Night. It is the moment the prompt hands people off to, and the handoff
  landed somewhere else.

  The names are generated from the terms each profile already declares — a
  material in front of a product type — rather than authored sixteen times
  over. So a beekeeper gets Wildflower Honey and a potter gets a Stoneware
  Mug, and the list stays right when a profile's vocabulary changes.

  Three trades cannot be generated from and say so. A farm's product types
  are categories, so its own names are kept. A musician's format and product
  type are the same axis, and pairing them gives "Colored Vinyl Cassette". A
  blank-slate profile seeds no vocabulary at all.

  Also fills a real hole found on the way: **seven trades seeded no event
  types**, so a potter had no Open Studio or Kiln Opening to put an event
  under, sample data or not.


- Four things any event can have, named for your trade: who else is on it,
  when people can arrive if that differs from when it starts, who can come,
  and where tickets are sold.

  These began as musician fields — support acts, doors, an age limit, a
  ticket link — and were nearly built as profile-conditional meta on that
  basis. They are not musician fields. **Two farmers sharing a booth is a
  support act**, and so is a co-teacher on a workshop or a guest maker at an
  open studio. Once that lands the rest follow: a cider tasting has an age
  restriction, a farm dinner sells tickets through Eventbrite, a workshop
  has a sign-in period before it begins.

  So they are four fields on every event, with the words coming from the
  producer profile through the filter 2.4.0 already shipped. A musician sees
  *Doors* and *Support Acts*; a farm sees *Gates open* and *Sharing the
  booth*; anyone else sees *Doors open* and *Also appearing*. One set of
  meta keys, so nothing forks by trade.

  Doors is a new field rather than a reinterpretation of the start time — a
  doors time at or after the start is kept but not shown, and the editor
  says why rather than discarding what was typed. A `sanitize_callback` is
  handed the value with no object id, so it cannot make that comparison; the
  readers do.

  Age restriction is free text. "18+", "All ages", "Licensed premises",
  "Under-12s with an adult" — a dropdown would be wrong within a week. The
  ticket link is sanitised as a URL rather than as text, since it is
  rendered as an href.

  They ship with their readers: the editor panel, both REST responses, and
  the event page. A field with no reader, or a reader with no field, is
  something this plugin has produced in both directions.

### Changed

- The Load Sample Data button now says that what it creates is published and
  visible to visitors. Every seeded post is created with `post_status =>
  'publish'`, and the banner warning about it is shown only to logged-in
  editors, so the button's own copy is where a producer finds out.



- Stored field names no longer carry one trade's vocabulary, or the name of
  the module that happened to register them. Nineteen keys were renamed, and
  an existing site is migrated on update with its values intact.

  Two things were wrong. The `_pkit_em_` and `_pkit_ss_` infixes were
  documented as collision avoidance between modules — but there is nothing to
  collide with inside a single plugin, and the convention was not followed
  anyway: core registered `_pkit_rsvp_cap` while the event module registered
  `_pkit_em_rsvp_enabled`, so one feature's settings sat under two prefixes on
  one post type. An infix by module also freezes a code boundary into storage,
  and code boundaries move. Making a field universal should not rename it.

  Separately, `growing`, `milling` and `farm` named one trade in fields every
  trade stores. The per-trade labels already covered this at the surface — a
  potter's `_pkit_milling_notes` reads "Preparation Notes", a musician's
  "Mastering Notes" — but a label filter cannot reach storage, a REST
  response, or a spreadsheet header, and those are the places an integration
  actually sees.

  The API follows: `farm_name` is now `source_name` and `milling_notes` is
  `processing_notes` in the sources endpoint and the matching ability.

- The product CSV export column `growing_notes` is now `production_notes`.
  Import still accepts the old header, because the migration can reach a
  database but not a spreadsheet already sitting on someone's desktop.

### Fixed

- The ProducerKit dashboard could not be reached by clicking. `add_menu_page()`
  registers a page callback but no submenu entry for itself, so once Sources
  and Locations attached with `show_in_menu => 'producerkit'`, core's
  `_add_post_type_submenus()` put them into `$submenu['producerkit']` first —
  and WordPress links a top-level menu to whatever sits at index 0. Clicking
  "ProducerKit" opened an empty Sources list, and the dashboard, which owns the
  sample-data controls, was reachable only by typing its URL.

  Registration now runs at priority 9, ahead of core's callback, and adds an
  explicit "Dashboard" submenu entry. Found on a real install.

- "Remove Sample Data" no longer reaches beyond sample data. It finished with
  two unscoped sweeps that deleted **every** orphaned availability and RSVP row
  on the site, including rows left behind by real products and events the
  producer had permanently deleted at some other time. Both tables already
  clean themselves up on `before_delete_post`, so the sweeps were redundant as
  well as over-broad; the belt-and-braces is kept for the case where a module
  was deactivated between loading and removing, but scoped to the sample IDs
  being removed.

- Removal is no longer capped at 200 posts per type.


- Editor sidebar panels no longer call a React hook conditionally. Nine of
  them bailed on the wrong post type *before* reading their meta, which means
  the hook ran on some renders and not others.

  It worked, which is why it survived: the post type does not change within a
  mount, so a panel either always returned early or never did and the hook
  count stayed consistent. It would have stopped working the moment any
  condition varied during a mount — "Rendered fewer hooks than expected", and
  the editor goes down with it. The panels written this week already avoided
  it; the older ones now match.

  A test asserts the rule, since it is mechanical and easy to reintroduce.

## [2.5.0] - 2026-09-06

Recurring events, and the plugin finally asking what you make.

A weekly market was previously one event with one date, which meant it fell
out of the upcoming feed the week after it started. It is now a series that
generates a real, bookable event for every Saturday — and any single one can
be cancelled for a holiday or moved, and stays that way when the series
changes.

Alongside it, three things found by using the plugin rather than reading it:
walking the getting-started guide end to end showed nothing ever asks a
producer what trade they practise, and shooting the screenshots turned up a
retailer page listing everything you make instead of what they stock.

### Fixed

- The availability board's product-type buttons now fade when the statuses
  currently shown leave them with nothing. The two filter rows narrow
  independently and the type buttons are rendered once, so a type whose only
  item is sold out gets a button — correctly, the item is on the board — and
  with sold-out hidden, pressing it emptied the board.

  Faded rather than disabled. Disabling would take the button out of the tab
  order, and pressing it stays a legitimate thing to do: an empty board is a
  real answer, and the footer already says how many of how many are showing,
  so nothing is communicated by colour alone.

  Only the status filter is applied when deciding. Narrowing the row by the
  active *type* as well would leave one button and no way back. The type
  already chosen never fades either — a selected button that looks
  unavailable reads as a fault rather than as information.

- A retailer's page listed everything you make rather than what they stock.
  `get_for_location()` included rows marked "available everywhere", on the
  reasoning that a product generally available is available here too. That
  holds for your own stand and the market you run. It does not hold for
  somebody else's shop, which carries what you delivered and nothing else — so
  a shop stocking four things listed eleven, on the one screen a customer
  might act on by driving there.

  General rows now reach a producer's own locations and not a retailer, with a
  `pkit_general_rows_apply_at` filter for consignment shelves and other
  arrangements that do not fit. A location with no type set keeps the old
  behaviour, so nothing disappears on upgrade.

  This also settles a disagreement: the inverse view, *Where to find it* on a
  product page, already excluded general rows, so the two directions had
  different ideas about what one meant.

- The availability board offered type filters that emptied it. `filter_types`
  came from `get_terms( hide_empty => true )`, which means "has a post
  assigned" rather than "is on this board", so a product with a type but no
  availability row kept its filter button. The counts were wrong the same way,
  showing posts carrying the term rather than items shown.

  Both now come from the items on the board — which is how the trait filters
  beside them have always worked, so the two rows in the same interface now
  agree about what they mean.

### Added

- ProducerKit now asks what you make. Everything downstream is named by that
  answer — which taxonomies exist, what every field is called, what the menus
  say, what a made-to-order request is called — and until now nothing ever
  prompted for it. The default is a farm, because that is where the plugin
  started, so a beekeeper quietly got somebody else's words and the longer
  they went the more a switch cost them in re-reading.

  A dismissible notice on the plugin's own screens, not a wizard and not an
  activation redirect. Walking the getting-started guide end to end showed
  the later steps are fine; only the first was missing. And hijacking the page
  load after activation is both rude and a known irritant in WordPress.org
  review.

  Detecting "never asked" needed care. `active_slugs()` falls back to `farm`,
  so it reports the same thing for a site that deliberately chose a farm and
  one that has never been asked — which are exactly the two cases that must be
  told apart. The prompt reads the option without its default instead, and
  tests pin both halves so a future change to the fallback cannot quietly
  break it.

  The dismissal is site-wide rather than per user: the choice being prompted
  for is site-wide, so nagging a colleague about a decision somebody already
  made is asking a question that is not theirs to answer.

- A **Recurrence** panel in the event editor. Recurring events worked in every
  respect except being settable: the rule could only be entered through
  WordPress's raw custom-field box, which meant enabling that panel in
  Preferences and knowing the meta key.

  The panel offers the patterns a market, a class or a pickup day actually
  uses — every week, every other week, the first or last weekday of the month,
  monthly on a date, yearly — worked out from the event's own start date, so
  most producers never see an RRULE. The raw field is still there behind
  *Custom rule…* for everything else.

  It also finally shows the refusals. The parser has always said exactly why
  it would not honour a rule — naming `BYSETPOS`, explaining that `COUNT` and
  `UNTIL` cannot both appear, that an ordinal like `2SA` needs a monthly
  frequency — and none of it reached anybody, because the sanitiser dropped an
  invalid rule and the write returned 200 with the value gone. A new
  `producerkit/v1/recurrence/preview` route asks the server, so validation
  stays in one place rather than becoming a second RFC 5545 parser in
  JavaScript that would eventually disagree with the first.

  The route answers 200 for an invalid rule rather than 400: a refusal is an
  expected answer to the question being asked, and a 400 would have the
  editor's fetch treat it as a network problem and show nothing — the silence
  this was built to end.

  And it previews the next eight dates. A rule is hard to read and a list of
  Saturdays is not, which is how a producer notices they picked the wrong
  weekday.

- Recurring events keep themselves topped up. A rule with no end date now
  generates a rolling window ahead of today rather than ahead of the series'
  own start, and a daily job slides it forward.

  The distinction is the whole feature. A window measured from the start
  stops moving the moment the series is saved, so a market created in 2026
  generates into 2027 and then quietly runs out of Saturdays a year later
  with nothing to notice it. Measured from today, a market that began a year
  ago still has most of a year ahead of it.

  The daily job is deliberately additive: it creates occurrences the moving
  window has reached and never updates or deletes one. It runs unattended,
  and a job that rewrites content while nobody is watching is how a producer
  loses an edit they made months ago and never finds out why. Reconciling
  changes — pruning dates a shortened rule no longer produces — stays on the
  save, where the person who asked for it is present.

  A series whose start date has been cleared is skipped rather than allowed
  to stop the others being topped up. The schedule re-creates itself on
  `init`, so a site updated by a git pull, which never runs an activation
  hook, gets it too.

  Closes the recurrence work: rules are read and refused, occurrences are
  real editable events, and the series no longer runs dry.

- Recurring events generate real occurrences. A weekly market is now a series
  post carrying the rule, and one `pkit_event` per Saturday parented to it —
  so RSVPs, capacity, guest lists and cancellation work on an occurrence
  unchanged, with no new concepts. That is the expensive shape and the right
  one: occurrences expanded at read time would have meant a single capacity
  pool shared across fifty-two Saturdays.

  **A single occurrence can be edited or cancelled and stays that way.** Move
  one week's start time, or cancel the Saturday that falls on a holiday, and
  the next regeneration leaves it alone — an occurrence a person has saved is
  marked, and the generator never writes to a marked occurrence again.
  Untouched ones still follow the series, so renaming the market renames all
  the Saturdays nobody has touched.

  Changing the rule so a date disappears deletes an untouched occurrence and
  **detaches** an edited one, which survives as an ordinary one-off event with
  its bookings intact. Throwing away someone's work because they shortened a
  season would be worse than leaving a stray event behind.

  Deleting a series takes its occurrences with it. `wp_delete_post()` only
  re-parents children of hierarchical post types and `pkit_event` is not one,
  so without this they would linger on the site pointing at a post that no
  longer exists.

  Occurrences are kept out of the events list by default — fifty-two
  near-identical rows a year would bury every one-off event — and reached
  through a link on the series row, which is also where a Recurrence column
  marks which rows are a series and which occurrences have been edited.

  Second of three steps. What remains is the rolling horizon: an unbounded
  rule currently generates 400 days ahead when saved and does not yet extend
  itself on a schedule.

- A recurrence-rule reader, and a refusal for the rules it cannot honour.
  `_pkit_recurrence_rule` had stored an RFC 5545 RRULE since it was registered
  and nothing ever read it — worse than an unused field, because
  `/events/upcoming` filters on the single start date, so a weekly market that
  began eight weeks ago is absent from the upcoming feed and present in the
  past one. As far as the API is concerned the market is over.

  This is a deliberate subset: `FREQ` (daily, weekly, monthly, yearly),
  `INTERVAL`, `COUNT`, `UNTIL`, `BYDAY` including ordinals like `1SA` and
  `-1SU`, `BYMONTHDAY` including `-1` for the last day, and `BYMONTH`.
  Anything else is refused **by name**. A rule carrying `BYSETPOS` that
  expanded without it would produce confidently wrong dates, and a producer
  would find out when nobody came.

  Expansion works in the site's timezone rather than on timestamps, so a
  market that opens at 09:00 still opens at 09:00 the week the clocks change.
  Monthly rules step from the first of the month, because PHP's own
  `+1 month` on 31 January gives 3 March — which would skip February and land
  twice in March. A month with no 31st simply does not fire, as RFC 5545 says.

  An invalid rule can no longer be saved. Note the limit: a REST write of a
  bad rule returns 200 with the value dropped, because a `sanitize_callback`
  is handed no object id and `register_post_meta()` has no validate hook. The
  editor panel that explains why comes with the generator.

  This is the first of three steps. It reads and refuses rules; it does not
  yet create anything. Occurrences become real event posts — so RSVPs,
  capacity and guest lists work unchanged — in the step after next.

- Featured products on an event. `_pkit_featured_product_ids` had been
  returned by two REST readers since it was registered and written by
  nothing, so a client could read the key and always get an empty array —
  the same shape as the sources bug, on a different post type. This is the
  writer: a picker in the event sidebar, mirroring the one products already
  use for sources.

  A farm at a festival can now name the three things worth the trip, and
  `/events/<id>/details` and `/events/upcoming` reflect it.

  The panel keeps its linked-product lookup separate from the list it offers
  to add, so a featured product beyond the first fifty, or one since
  unpublished, still renders as a row that can be removed rather than
  vanishing from the panel while staying in the meta.

## [2.4.0] - 2026-09-05

Three sales formats a beekeeper actually uses, and two features that turned
out never to have worked.

Retailer stock answers the question a combined availability board cannot:
someone in town wanting a jar today needs to know which of four shops to walk
to. Deposits answer the one a nucleus colony raises, and building them
uncovered that pre-orders could not be paid for through WooCommerce at all —
the pricing and the order-raising both existed and nothing called them
together. Sources had four fields with nowhere to type them, complete on
every layer except the one a person touches.

### Added

- A committed translation template at `languages/producerkit.pot`, generated
  by `bin/make-pot.sh`. WordPress.org builds catalogues from the hosted plugin
  once it is listed, so this is not required — but a template in the
  repository lets someone translate before the listing exists, and a diff on
  it shows which strings a change added or removed, which is the cheapest way
  to notice a control that shipped hard-coded.

  Checked in three places, because the failure is silent: a stale template
  still loads and still translates, just without whatever was added since.
  `bin/validate-config.php` fails if it is missing, was generated for another
  text domain, or declares a version other than the plugin's. CI regenerates
  and compares. The build refuses to package without it.

  The comparison ignores `POT-Creation-Date`, `X-Generator` and
  `Project-Id-Version`, which churn on every run for reasons that have nothing
  to do with the strings — a byte comparison would fail on all three and teach
  everyone to ignore the check. It also separates its two failure modes:
  strings appearing or vanishing is translation work, while source references
  moving because a line shifted is a one-command fix that loses nothing.

  Also adds the `Domain Path` header, which was missing.

- Producer profiles now re-word fields, not just taxonomies and post types.
  A musician cataloguing a release read "Farm / Origin Name", "Location",
  "History" and "Milling / Process Notes"; they now read Label, Studio,
  Background and Mastering Notes. A beekeeper reads Apiary, Yard Location,
  Forage Notes and Extraction Notes.

  The data model was already right — who this came from, where, and what was
  done to it in between are the right three questions for a record label, a
  tannery or a mill. Only the words were wrong, so the meta keys are
  untouched and a test asserts data survives a profile switch.

  Help text moves with the label, because re-labelling a field and leaving
  the sentence under it talking about grind and cure is the same mistake one
  line further down. A profile may override either half of the pair.

  Fourteen profiles carry wording; the rest keep the farm defaults. Labels
  reach the editor through the same inline settings object that already
  carries the request vocabulary, so no new REST route was needed.

  This also settles a disagreement nobody had noticed: the front-end template
  said "Farm" and "Milling Notes" where the sidebar said "Farm / Origin Name"
  and "Milling / Process Notes", for the same two fields. Both now read from
  one source, and a test fails if either stops.

- An editor panel for sources. The `pkit_source` post type registered four
  fields — origin name, location, history and milling notes — rendered them
  on the front end, returned them from REST and reported them through the
  list-sources ability, and offered nowhere to type any of them. The
  editor-script map covered products, locations and events; `pkit_source` was
  never in it and `editor-source.js` did not exist.

  Not strictly unwritable: the post type declares `custom-fields` support, so
  someone who enabled that panel and knew the meta keys could set them by
  hand. That is the absence of a feature rather than one.

  A test now cross-checks the thing that let this through — every layer was
  individually complete, so nothing was obviously broken. For each post type
  with an editor script, every registered meta key must appear in it or be
  listed with a reason. It found two more the same day (issue #37).

### Added

- Per-product deposits on pre-orders. A product can now take a fixed amount
  per item, a percentage of the line, or the full price up front, with
  everything else left for pickup — and reserve-only stays the default, so an
  existing catalogue does not start charging when this ships.

  A fixed deposit scales with quantity, because "$50 per nuc" means $100 for
  two. A deposit larger than the line it sits on is charged as the full amount
  rather than raised as an order that owes the customer money, and a deposit of
  zero is treated as a reservation instead of a $0.00 order. The two halves of
  a split always sum to the line exactly: the balance is derived by
  subtraction, since two independently rounded figures can miss by a cent and
  a customer quoted $50.00 now and $149.99 later on a $200.00 line will notice.

  The balance is collected either way, chosen per pre-order rather than baked
  into the product: raise a second order and send a payment link, or take the
  money at the pickup table and mark it paid. The in-person route deliberately
  creates no WooCommerce order — money handed over at a table is not something
  the store witnessed, and inventing an order to represent it would make its
  takings wrong.

### Fixed

- Editor-facing JavaScript is now translatable. The PHP side of this plugin
  has always been fully translated, and every control sitting beside it — the
  three CPT sidebar panels and ten of the eleven blocks — was hard-coded
  English. 161 strings a translator simply could not reach, because
  `wp i18n make-pot` only sees what is wrapped. Running it before and after:
  685 strings and 26 JavaScript references become 858 and 241.

  Wrapping alone would not have been enough for the sidebar panels. They are
  not blocks, so nothing registered a translation catalogue against their
  handles, and their `__()` calls would have run and resolved to themselves.
  Blocks get that for free from `block.json`'s `textdomain`, which
  `WP_Scripts::set_translations()` honours by also adding the `wp-i18n`
  dependency.

  Option values, class names, icons and CSS stay untranslated, which matters
  more than the wrapping: a translated `value` is not a cosmetic bug but a
  broken control, and it would break only in locales nobody here tests in. A
  test asserts both directions.

  One Placeholder message was assembled by string concatenation and is now
  built with `sprintf`, since word order differs by language and the fragments
  could not be reassembled correctly.

### Changed

- Made-to-order requests are now worded per producer profile. "Commission" is
  the right word for a potter, a painter or a taxidermist, and the wrong one
  for most other people this plugin serves: a beekeeper asked about bulk
  honey, mated queens or wax answers an enquiry, and a grower takes a special
  order. Showing a beekeeper's customer the word "commission" makes the form
  read as though it belongs to someone else's business.

  Post types and taxonomies already re-labelled themselves through
  `pkit_post_type_names` and `pkit_taxonomy_names`. Commissions are rows in a
  custom table rather than posts, so they flowed through neither and were left
  speaking one trade's language to everybody. A new `pkit_commission_names`
  filter closes that gap, with four slots rather than the usual triple —
  the concept also needs a verb, since "Commission a piece" and "Ask about
  bulk orders" are not the same sentence with a noun swapped.

  Six profiles now override it: beekeeping (Enquiry), farm and bakery (Special
  Order), musician (Booking), author and comics (Request). The craft profiles
  keep "Commission", because for them it is correct.

  Only wording moved. The `'commission'` type string, the table, the REST
  routes, the hook names, the four ability names and the block name are all
  identifiers other people build against, and a test asserts each one is
  unchanged. The request form block's inserter title is now the trade-neutral
  "Request Form".

### Fixed

- Pre-orders could never be paid for through WooCommerce. `price_preorder()`
  had computed lines and totals since the module was written, and
  `create_order()` had known how to raise an order for either request type,
  but nothing ever called the two together — the only caller was
  `checkout_for_commission()`. The pricing function's sole references outside
  the module were in its own tests, which is why it looked finished. The
  readme meanwhile promised a payment link for "a request", which is a
  pre-order or a commission; it was only ever true for commissions.

  Same shape as the commissions bug in 2.0.0: two individually-correct halves
  with nothing joining them, and tests on each half that made the whole look
  done.

- WooCommerce feature-compatibility declarations for High-Performance Order
  Storage (`custom_order_tables`) and Cart & Checkout Blocks
  (`cart_checkout_blocks`), plus the `WC requires at least` and
  `WC tested up to` plugin headers that make WooCommerce recognise this as an
  extension in the first place.

  The two halves have to ship together. WooCommerce only inspects plugins
  carrying a `WC tested up to` header, so without it ProducerKit was invisible
  to the compatibility screen — it appeared in no bucket at all. But adding
  that header alone is worse than omitting it: `custom_order_tables` defaults
  to treating undeclared plugins as incompatible, and WooCommerce then greys
  out the HPOS setting for the whole store. Verified on WooCommerce 11.1.0 —
  header without declaration put the plugin in the blocking list; header with
  declaration cleared it.

  Both claims are true rather than aspirational. Nothing here reads or writes
  order storage directly: settlement keeps its own `order_id` mapping in its
  own table and checkout goes through `$order` CRUD, and the entire WooCommerce
  surface is four `woocommerce_order_status_*` transitions, which behave
  identically under HPOS and under the block checkout. A test pins that surface
  so a future cart or gateway hook cannot quietly falsify the declaration.

## [2.3.0] - 2026-09-04

The trade fields a producer profile switches on now do something everywhere
they appear, and the plugin stops looking like it is only for farms.

### Added

- **Filter the availability board by trade field.** A potter with a hundred
  pieces can ask for everything in stoneware. Each field the active profile
  switches on gets its own row, and the fields narrow together — Stoneware and
  Ash Glaze shows what is both. Rows are built from the terms actually on the
  board, and a field with only one value gets no row, because that is a control
  that cannot change what you see.
- **A Trade Details panel in the product editor.** These fields were reaching
  the editor through WordPress's generic taxonomy panels, so a maker filled in
  price and unit in one place and Clay Body somewhere else. They are now
  together, and the duplicate panels are gone.
- **Six new Abilities**, bringing the total to twenty. Commissions had none at
  all and RSVPs had only the visitor-facing create, so an agent could answer
  "which pre-orders are due for pickup?" and not "which commissions are waiting
  on a quote?" or "who is coming Saturday?". Adds `list-commissions`,
  `count-commissions-by-status`, `send-commission-quote`,
  `update-commission-status`, `list-event-rsvps` and `cancel-rsvp` — all gated
  on `edit_others_posts`, matching the screens that guard the same records, and
  none of them return a token.

### Changed

- **The icons no longer name one trade.** A carrot sat on the product editor
  panel and in the block inserter, a hammer on the commission form, a leafy
  green and a sheaf of grain on the dashboard — and a carrot at the top of
  every email the plugin sent, to a potter's customers and a band's mailing
  list alike. The catalogue is now a tag everywhere it appears.

### Fixed

- The optional taxonomies pluralised their REST base by appending "s", giving
  `finishs`. A REST base is a public route name, so it is now spelled out.

## [2.2.0] - 2026-09-03

Every request this plugin takes from a visitor can now be reached again by the
person who made it. Previously none of them could: a commission quote link
404'd, an RSVP was unreachable once the tab closed, and a pre-order handed out
a "cancellation code" with nowhere to enter it.

### Added

- **A page behind every request.** Commission quotes, RSVPs and pre-orders each
  open from a link with the visitor's own token, showing what they booked and
  offering the one action that makes sense — accept or decline, cancel, cancel.
  Actions are POSTs with a nonce, never GETs, so a mail client prefetching a
  link cannot cancel someone's booking.
- **Guest confirmation emails for RSVPs**, which did not exist at all: every
  notification went to the site admin. The confirmation carries the event, the
  date, the party size and the link to the booking.
- **A cancellation link in the pre-order confirmation.** The form asked people
  to keep a code and the email left it out.
- **An RSVPs admin screen** — the guest list per event with headcount and spots
  left, one-click cancellation, and CSV export for working the door. Cells that
  a spreadsheet would execute as formulas are escaped; a guest controls their
  own name.

### Changed

- Reading a guest list requires `edit_others_posts` rather than `edit_posts`,
  matching commissions. Filterable via `pkit_rsvp_manage_cap`.
- Deleting an event or a pickup location now removes the RSVPs and pre-orders
  that belonged to it, rather than leaving names and email addresses pointing
  at a post that no longer exists. Trashing still keeps them, since a trashed
  event can be restored.

### Added (housekeeping)

- **`uninstall.php`**, which did not exist. Schema versions, the cron hook and
  rate-limit records always go; products, locations, events and the requests
  attached to them only when the site has ticked a box under ProducerKit →
  Producer Profile. Off by default, because deleting a plugin to troubleshoot
  should not destroy a catalogue.


## [2.1.0] - 2026-09-02

Commissions did not work in 2.0.0. A maker could send a quote and no customer
could accept it. This release makes the feature function and fixes the money
handling around it.

### Added

- **A quote confirmation page.** The accept/decline route is POST-only so that
  a mail client prefetching a link cannot accept a quote on a customer's
  behalf — but the email could only send a clickable link, which is a GET, so
  every customer who clicked got a 404. The link now opens a page showing the
  price, the estimated date and what was asked for, with buttons that post the
  decision. Served at `?pkit_quote=<token>`, `noindex`, and `no-referrer` so a
  quote link cannot travel further than the person it was sent to.
- **Re-quoting.** A quote can be revised, or reissued after the 30-day expiry.
  Previously the customer was told to ask for a new link and the maker had no
  way to send one.
- **Pagination** on the commissions screen, which stopped at 100 rows.

### Fixed

- **Pre-orders could be undercharged.** The checkout guard used a schema.org
  price heuristic that reads the first run of digits: "2 for $5" became 2.00
  and "$1,200.00" became 1.00. Any line that is not one unambiguous amount now
  refuses the checkout and names the product.
- **Customer details were publicly readable.** The hidden product raised for a
  commission was saved with WordPress's default published status, so the
  customer's name and their verbatim request were served at `/?p=<id>` to
  anyone who guessed the id. Now private, and the description no longer
  carries the customer's words at all.
- **One admin click could permanently break a commission**, leaving it marked
  quoted with no price and no token, in a state the quote form would not
  reopen.
- **An accepted commission never produced a payment link**, because the code
  that raises the order had no caller.
- **Paying an order could settle nothing**, because the link between order and
  request was not checked before a payment URL was handed out.
- Settlement ran twice per payment, overwriting the payment time with the
  fulfilment time.
- Reading customer records and issuing binding quotes required only
  Contributor. Now Editor, filterable via `pkit_commission_manage_cap`.
- The public commission endpoint returned database columns added by the
  WooCommerce module.
- Retrying a failed checkout created a duplicate hidden product each time.
- Commission rate limiting hashed visitor IP addresses without a salt.
- A commission's type and material displayed as raw slugs
  ("live-edge-walnut") in the admin and in emails.
- Settlement columns could never be added on a site that enabled the
  commissions module after the WooCommerce one, and a failed table creation
  was never retried.
- Around twenty database queries were run to draw the commission screen's
  filter row, and four per order status change store-wide.


## [2.0.0] - 2026-09-02

A breaking release. **There is no upgrade path from 1.x.** Every stored
identifier was renamed, and no migration is provided — see *Removed* below
before updating any site that ran 1.1.0 or earlier.

### Added

- **Producer profiles.** Sixteen trades — Farm, Bakery, Beekeeping, Musician,
  Author, Comics & Graphic Novels, Painting & Drawing, Screen Printing,
  Taxidermy, and seven crafts — each re-labelling the product taxonomies and
  seeding that trade's vocabulary. A site may run **more than one**: which
  fields exist and which terms are seeded union across the active profiles,
  while the wording resolves per person, so two people sharing an install each
  read the same field in their own trade's words.
- **Commissions module**, merged in from wc-artisan-tools: made-to-order
  requests with a quote round-trip, its own table, an enforced status machine,
  an admin queue, a request-form block, and five emails.
- **Optional WooCommerce module.** Absent WooCommerce, requests settle
  directly; present, they can settle through it.
- **Three optional product taxonomies** — Material, Finish, Component —
  registered only when a profile asks for them, and rendered on the Product
  Card and the single product page under the viewer's own labels.
- `Core\Requests`, a shared substrate behind every public form: salted IP
  hashing, client-IP resolution, token issue, honeypot, and spam-guard
  delegation that degrades to allow when Onsite Spam Guard is absent.

### Changed

- **Admin menu consolidated.** Five top-level items became three, kept
  adjacent by a `menu_order` filter. Sources and Locations are nested; the
  catalogue and events stay top-level because nesting a post type also hides
  its taxonomy submenus.
- **Menu labels avoid collisions.** The catalogue reads **Catalog** and events
  read **Calendar**, because WooCommerce owns "Products" and The Events
  Calendar owns "Events" in the same sidebar. The content is still Products
  and Events wherever the word appears in a sentence.
- **One Interactivity store.** Six per-block stores became a shared
  `producerkit` namespace with feature modules; block view scripts are now
  import shims. Per-block JavaScript fell from 800 lines to 147.

### Fixed

- **RSVP through an Event Card did not record that an event had filled.** The
  card and the list each carried their own copy of the submit action in the
  same store namespace; the copies had drifted, and on a page holding both
  blocks whichever loaded second silently decided the behaviour for both.
- Commission rate-limit keys hashed the client IP with bare `md5()`, which is
  reversible by brute force over the IPv4 space. All IP hashing is now salted
  with `wp_salt( 'auth' )`.
- The Onsite Spam Guard call passed a single wrapper array where the function
  takes `( array $fields, string $context )`, so the context was sent as a
  field and the guard's hidden fields never reached it from a JSON body.
- The QR helper's registered path and its filename disagreed after the rename,
  so the script 404'd.
- Block wrapper attributes were run through `wp_kses_data()` in one block,
  which double-encodes `&` in an attribute string.

### Removed

- **The `lfuf` prefix, with no migration.** Post types, taxonomies, meta keys,
  tables, options, cron hooks, transients, block names and the REST namespace
  were all renamed: `lfuf_*` to `pkit_*`, and `lfuf/*` to `producerkit/*`.
  Content stored by 1.x is **not** read by 2.0.0 and is not converted.

  This was done deliberately while the plugin had no installed base. If you
  are running 1.x with real data, do not update — export first, or stay on
  1.1.0.


## [1.1.0] - 2026-08-03

### Added
- Products with no featured image now fall back to a muted illustration chosen
  by their product type, so the availability board and product cards stay
  visually even on a site that has not uploaded photos yet. Art ships for the
  five types the plugin seeds by default; a product whose type has no art
  renders no image, exactly as before.
- `pkit_product_placeholder_url` filters the chosen placeholder. Return `''`
  to switch the feature off entirely.

## [1.0.2] - 2026-08-03

### Fixed
- The availability table was never created on MySQL servers running with
  `STRICT_TRANS_TABLES` — the default since MySQL 5.7. Its `notes` column was
  declared `TEXT NOT NULL DEFAULT ''`, and MySQL forbids defaults on BLOB/TEXT
  columns: a permissive server drops the default with a warning, but a strict
  one rejects the `CREATE TABLE` outright. Every feature that reads
  availability — the board, the badge, quick entry, the Fresh Sheet, the REST
  endpoints and the abilities — silently had no table to read. The column
  needed no default in the first place, since `upsert()` is its only writer and
  always supplies a value.
- On permissive servers the same declaration made `dbDelta()` retry an
  impossible `ALTER … SET DEFAULT` on every run, logging a database error each
  time.
- The availability table now self-heals on `plugins_loaded` when its stored
  schema version is behind, matching what the RSVP and pre-order tables already
  did. Sites whose activation failed under strict mode get their table without
  needing a manual deactivate/reactivate. `pkit_availability_db_version` was
  previously written but never read.
## [1.0.1] - 2026-08-02

### Fixed
- Relative times on the stand status banner and the admin dashboard were off
  by the site's UTC offset — a stand toggled seconds ago read "4 hours ago" on
  a UTC-4 site. `strtotime()` returns a true epoch while
  `current_time( 'timestamp' )` returns epoch plus the offset, and the two were
  being compared directly.
- The daily availability cleanup was scheduled from that same local-wall-clock
  value, but `wp_schedule_event()` expects a real epoch, so the "03:00" job
  actually ran `gmt_offset` hours away from 3am — only correct on UTC sites.
  Now resolved through `wp_timezone()` and covered by a regression test across
  four timezones.

## [1.0.0] - 2026-08-02

### Added
- Initial public release.
- **Products and sources.** Products carry price, unit, product type and
  season. Sources document where things come from — partner farms, grain
  origins, milling notes — and link to the products they feed into.
- **CSV import/export** for products, with a downloadable template and
  optional featured-image sideloading from URLs.
- **Availability board block** — a live, filterable board of what is available
  right now, grouped by product type, with abundant/available/limited/sold-out
  badges. Plus an inline **availability badge** block for a single product.
- **Availability quick entry**, an admin screen that batch-updates every
  product from one page. Statuses can carry a note ("~3 bunches left") and
  expire on their own.
- **Per-location payment options** — Venmo, Cash App, PayPal, a custom payment
  link, and accepted-payment badges for cash, check, SNAP/EBT and WIC/Senior
  FMNP vouchers. Payment links render as a scannable QR code, generated in the
  browser by a bundled MIT library rather than an external service.
- **Pay-at-pickup pre-orders.** Visitors reserve products for a pickup date and
  pay at the stand — no payment processing and no checkout. Orders are rate
  limited and honeypot-protected, staff move them through pending → confirmed →
  ready → picked up from a dedicated screen, and both sides get email.
- **Harvest list**, aggregating active pre-orders into per-pickup-date totals
  of each product to have ready.
- **Schedule-aware pickup dates**, validated against the location's weekly
  schedule, season dates and per-location closed-dates list, so nobody can
  order for a day the stand is shut.
- **Fresh Sheet** — a print-ready one-pager of today's availability with
  prices, hours, payment options and a payment QR code.
- **Structured data**: products emit schema.org Product/Offer with price and
  live availability, locations emit LocalBusiness with address, coordinates,
  opening hours and accepted payments.
- **Stand status** — a live open/closed banner block with an optional message,
  an admin-bar quick toggle, and a location info block for address, hours and
  payment options.
- **Farm events** with event types, schedules and optional donation links.
  Visitors RSVP with a party size and receive a cancellation token; RSVPs are
  rate limited, capacity is enforced atomically, and email is optional.
- **Ten blocks** in a dedicated category, server-rendered and kept fresh on the
  front end with the WordPress Interactivity API.
- **REST API** for products, availability, locations, stand status and events.
- **Abilities API** support on WordPress 6.9+: fourteen operations registered
  with JSON Schema input/output and capability checks, so agents and automation
  can discover and call them.
- **Modular architecture** — every feature module except the core data layer
  can be switched off through the `pkit_active_modules` filter.

[Unreleased]: https://github.com/jwincek/producerkit/compare/v2.12.0...HEAD
[2.12.0]: https://github.com/jwincek/producerkit/compare/v2.11.0...v2.12.0
[2.11.0]: https://github.com/jwincek/producerkit/compare/v2.10.0...v2.11.0
[2.10.0]: https://github.com/jwincek/producerkit/compare/v2.9.1...v2.10.0
[2.9.1]: https://github.com/jwincek/producerkit/compare/v2.9.0...v2.9.1
[2.9.0]: https://github.com/jwincek/producerkit/compare/v2.8.0...v2.9.0
[2.8.0]: https://github.com/jwincek/producerkit/compare/v2.7.0...v2.8.0
[2.7.0]: https://github.com/jwincek/producerkit/compare/v2.6.0...v2.7.0
[2.6.0]: https://github.com/jwincek/producerkit/compare/v2.5.0...v2.6.0
[2.5.0]: https://github.com/jwincek/producerkit/compare/v2.4.0...v2.5.0
[2.4.0]: https://github.com/jwincek/producerkit/compare/v2.3.0...v2.4.0
[1.1.0]: https://github.com/jwincek/producerkit/releases/tag/v1.1.0
[1.0.2]: https://github.com/jwincek/producerkit/releases/tag/v1.0.2
[1.0.1]: https://github.com/jwincek/producerkit/releases/tag/v1.0.1
[1.0.0]: https://github.com/jwincek/producerkit/releases/tag/v1.0.0
