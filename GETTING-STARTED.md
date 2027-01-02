<!-- Generated from docs/getting-started.tpl.md by bin/make-guide.js — do not edit by hand. -->

# Getting Started with ProducerKit

Welcome! This guide walks you through setting up your website's tools — your farm stand status, availability board, events, and more. You don't need to know how to code. Everything here happens through the WordPress admin.

The examples below use **Farm**'s words, because that is the trade this site is set up for. If you keep bees, throw pots, bake, print or record something else, do **Step 1** first — change the trade and this guide changes with it.

---

## First Things First

After the plugin is activated, you'll see a **ProducerKit** menu in your WordPress sidebar. Click it to see the dashboard — it shows how much content you have, your farm stand's current status, and which parts of the plugin are switched on. You can switch off the ones you do not use, like pre-orders or made-to-order requests; it tells you what each is holding first, and never deletes anything. If anything needs attention (like products without photos or events without dates), a **Needs Attention** section will flag those items with direct links to fix them.

Two of the plugin's menus are named to stay out of the way of other plugins:
**Catalog** is your products (WooCommerce owns "Products"), and **Calendar** is
your events (The Events Calendar owns "Events"). Locations and Sources live
inside the **ProducerKit** menu.

---

## Payments, QR Codes, and Pre-Orders

**Payment options**: edit a Location and open the **Payment Options** panel in the sidebar. Add links (Venmo, Cash App, PayPal, or a custom payment URL) and badges for other accepted payments (cash, check, SNAP/EBT, market vouchers). They appear in the Location Info block, your farm stand banner, and the location's page. With more than one location, the panel offers to copy the list from one you have already set up, so you do not type it twice.

**QR code**: in the Location Info block's settings, turn on **Show payment QR code**. Visitors scan it to open your first payment link — and if you print the page, the code enlarges for use as a sign.

**Pre-orders**: add the **Pre-Order Form** block to a page. Visitors pick products and a pickup date and pay when they collect. Manage orders under **ProducerKit → Pre-Orders**: confirm them, mark them ready (the customer gets an email if they left one), and mark them picked up. Sold-out products are hidden from the form automatically. So is anything with no price, unless you've marked it available, limited or abundant, so finished work you only want to show isn't offered. Pickup dates respect the location's weekly schedule and season, and you can block specific dates (holidays, closures) under **Schedule & Season → Closed Dates** when editing the location.

**Taking money up front**: by default a pre-order is a reservation and nothing is charged. If you use WooCommerce, you can mark a product to take a **deposit** or the **full price** when someone orders it. First go to **ProducerKit** and press **Switch on** beside **WooCommerce Settlement** in the **Modules** table; it starts off. WooCommerce also needs an online payment method switched on, under **WooCommerce → Settings → Payments**. Cash on delivery doesn't count. Then open the **Pre-Order Payment** panel when editing that product, and give it one clear price, like "$40". A $50 deposit on a nucleus colony takes $100 for two and leaves $300 for pickup; anything else in the same order still asks for nothing.

The customer goes on to the payment page as they order, and gets the link by email too. Paying confirms the order. Until then it says "not paid" under **ProducerKit → Pre-Orders** and stays off the harvest list, unless you confirm it yourself. The balance is yours to collect either way: press **Email payment link**, or take it at the table and press **Paid in person**. If somebody cancels after paying, you get an email. Nothing is refunded for you; do that in WooCommerce.

**Quotes**: when you send a quote, **Up front** says how much of the price you want when it's accepted. Put 100% for the full price, 50% for half, 0 for nothing until the piece is finished, or choose an amount instead of a percentage. The line below shows what that comes to, and the customer sees the same terms before they accept.

For a longer job, press **Add a payment in between**. Say when it's due, such as "When the design is approved", and how much it is. You can add up to four, and whatever they leave is due when the piece is finished. Ask for each one when it's time, with **Email payment link** on the request. The next time you press the button, it offers what you typed last.

If your WooCommerce shop charges tax, each quote has a **Charge sales tax** box. Untick it for a job that isn't taxed, and the customer pays exactly what the quote says. Which jobs are taxed depends on where you sell, so ask your state or an accountant.

Open **What the price covers** to add what is included, how many rounds of changes, how the work can be used, and a note. All of it is optional. The customer sees it before accepting, and it stays on the request for both of you.

With **WooCommerce Settlement** switched on, somebody who accepts goes on to pay that amount, and gets the link by email too. Paying moves the request to **In progress**. When you press **Complete**, they are emailed a link for everything they still owe. What they have paid is on the same screen where you send quotes, with the same two buttons. If the customer said yes on the phone, press **Accepted** yourself, then **Email payment link**. Without WooCommerce, the customer is told the terms and that you will be in touch about payment.

**Selling online**: pre-orders are for pickup. To sell something you ship, or that comes in sizes, set it up as a WooCommerce product first, with its sizes, prices, stock and shipping. With **WooCommerce Settlement** switched on, edit the product in ProducerKit, open the **Online Shop** panel and choose the WooCommerce product under **Sold as**. Its page then shows the shop's price and a **Buy online** button, and "Sold out online" once it's gone. Change the price in WooCommerce and it changes everywhere.

After the first one, you needn't set each product up by hand. In the same panel, under **Copy sizes and prices from**, choose a WooCommerce product that already has the right ones, and press **Create shop product**. You get a draft with this product's name, picture and text. Check it, enter how many you have if you count stock, and publish it in WooCommerce to put it on sale.

To do many at once, open your catalog list, tick the ones you want, and choose **Create shop products** under **Bulk actions**. Each is copied from your newest shop product of the same type. Set up one of each type by hand first, such as one print and one set of cards. Anything of a type that isn't in your shop yet gets only its own price. Then, in WooCommerce, you can tick the drafts and publish them together with **Bulk actions → Edit**.

**Limited editions**: if only so many will ever be made, WooCommerce can sell them and ProducerKit numbers them. Edit the WooCommerce product. If each size is an edition of its own, open that size under **Variations**; if one edition covers every size, or there is only one, open **Inventory**. Put how many there will be under **Limited edition of**. Each one sold gets the next number, which you and the buyer both see on the order.

If you have sold some already, or are keeping a few, list them under **Numbers already gone**, such as 1-7, 12. To give a buyer a particular number, open their order, press **Change the number** and then **Update**. **Print certificate**, on the order, makes a page to sign and send along. Decide the size before the first one sells, because it can't change after that.

A product with sizes is left off the pre-order form, because the form has no way to ask which one.

**Making what you've sold online**: **ProducerKit → Make List** adds up your paid WooCommerce orders by product and size, so you can make a whole batch at once. If you print for a living it's called the **Print List**. Enter how many you've done and press **Mark as made**; the oldest orders are filled first. They stay in a second table until you mark the order **Completed** in WooCommerce, which is also what takes it off the page. If one is spoiled, press **Make again**. For something you never make to order, such as an original, press **Leave off this list**.

**Harvest list**: on the Pre-Orders screen, click **Harvest List** for per-pickup-date totals of everything to have ready — print it and take it to the field.

**Price Sheet**: under **ProducerKit → Price Sheet**, print what's for sale with prices, your hours, payment options, and a payment QR code — the sign for your farm stand. If you sell from a stand, it lists what you've marked available today. For any other trade, it also lists everything with a price until it's sold out.

---

## Step 1: Choose Your Trade

Do this before anything else. It is a short list to tick, and it decides what
the rest of the plugin calls things.

1. Go to **ProducerKit → Producer Profile**.
2. Tick what you make, more than one if you like — Farm, Bakery,
   Beekeeping, Pottery, Woodworking, Jewelry, Leather, Fiber Arts, Metalwork,
   Screen Printing, Painting & Drawing, Visual Arts Studio, Taxidermy, Author,
   Comics, Musician, or General.
3. Save.

Everything downstream follows from it. Where a farm records a **Farm / Origin Name** and **Milling / Process Notes**, a beekeeper records an **Apiary** and
**Extraction Notes**, and a musician a **Label** and **Mastering Notes** — the
same three questions, in each trade's own words. The optional product fields
only exist for trades that asked for them, so a farm never sees them at all
and a potter gets **Clay Body**, **Glaze** and **Firing Method**. Even the word for a made-to-order request changes: a potter takes
a **Commission**, a beekeeper answers an **Inquiry**, a grower takes a
**Special Orders**.

You can change it later and nothing is lost — switching a profile off leaves
its terms in the database — but picking it now saves renaming things around
work you have already typed.

**More than one trade on one site?** You can turn on several. The fields
combine, and further down the same screen each person can pick which trade's
wording *they* read — so a farm that also bakes can have one of you reading
Milling Notes and the other reading Baking Notes.

Once you have chosen, the plugin adds default terms for your trade — for Farm that is Product Types (Produce, Bread, Baked Good, Pantry Good, Seedling), Seasons (Spring, Summer, Fall, Winter), and Event Types (Pizza Night, Potluck, Farm Dinner, Workshop, Farm Tour, Seed Exchange, Mini Market). You can use these as they are, rename them, or delete the ones you don't need.

---

---

## Step 2: Set Up Where You Sell

Your farm stand needs to exist as a Location in WordPress before you can show when it's open.

1. Go to **ProducerKit → Locations**, then **Add New**.
2. **Title**: `Farm Stand` (or whatever you call it).
3. In the post editor sidebar, you'll see a **Location Details** panel with proper form fields:
   - **Location Type**: Pick the nearest match. **Farm Stand** and **Studio or Workshop** are the ones you open and close yourself, so they get a button in the admin bar.
   - **Address**: `123 Farm Road, Yourtown, ST 00000`
   - **Hours**: `Saturdays 1:00 – 4:00 PM, May – December`
   - **Venmo Handle**: Your Venmo username (without the @). A payment link is generated automatically.
   - **Latitude / Longitude**: Optional. Used for map links.
   - **Currently Open**: Toggle this on when your farm stand is open.
   - **Status Message**: Optional message like "Back at 2 PM" shown alongside the open/closed badge.
4. Expand the **Schedule & Season** panel:
   - **Season Start / End**: Pick your dates with the date pickers. Leave blank if open year-round.
   - **Auto-toggle from schedule**: Turn this on if you want your farm stand to automatically open and close on schedule.
   - **Weekly Schedule**: Click **Add Day** to set your farm stand hours. Pick the day, set open and close times. Add as many days as you need. The × button removes a day.
5. **Publish** the location.

You should now see a green or red dot in the admin bar at the top of every page — that's your farm stand toggle. Open it, pick your farm stand, and open or close it from anywhere.

---

## Step 3: Add Your Products

Products are everything you sell — produce, bread, baked goods, seedlings, pantry items.

1. Go to **Catalog → Add New**. (Your products live under Catalog, not Products — WooCommerce owns that menu.)
2. **Title**: The product name (e.g., `Arugula`, `Country Sourdough`).
3. Add a **Featured Image** — this shows up on the availability board.
4. In the sidebar, you'll see a **Product Details** panel:
   - **Price**: Whatever you want to display (e.g., `$4`, `$12`, `Donation`).
   - **Unit of Sale**: Pick from the dropdown (bunch, loaf, pint, pound, etc.) or choose "other" to type a custom unit.
   - **Growing / Baking Notes**: A short note shown to visitors (e.g., `No-till, heirloom variety`).
5. If this product came from somewhere worth naming — a partner farm, a mill, a tannery, a particular hive — expand the **Sources** panel to link it. Create sources first under **ProducerKit → Sources**: each one records who it came from, where, and what was done to it in between, in your trade's own words.
6. In the right sidebar, assign a **Product Type** (Produce, Bread, Baked Good, Pantry Good, Seedling).
7. Assign **Seasons** (Spring, Summer, Fall, Winter) for when this product is typically available.
8. **Publish**.

Repeat for each product. Don't worry about getting them all in at once — you can add more throughout the season.

**Tip**: The Products list table shows price and availability status at a glance. You can sort by price.

**Bulk import**: If you have many products to add at once, go to **ProducerKit → Product Import**. Export your existing products to get a CSV file, or make one with the columns listed on the page, edit it in a spreadsheet, and upload it to create or update products in bulk. The export is for editing, not a backup: it leaves out the full description and the details your trade adds. Leave a column out and products you already have keep what's there, so a sheet of titles and prices changes only the prices. This needs an Editor or Administrator account.

---

## Step 4: Update Weekly Availability

This is the task you'll do most often — probably every Saturday morning.

1. Go to **ProducerKit → Availability** in the sidebar.
2. You'll see all your products in a table with thumbnails and prices. For each one:
   - Pick a **Status**: Abundant, Available, Limited, Sold Out, or leave it blank (not listed).
   - Add a **Quantity Note** if helpful (e.g., `~3 bunches left`, `Last 2 loaves`).
3. **Shortcut**: Click **Copy Last Week** to pre-fill from your current availability. Then just adjust the few things that changed.
4. Set the **Effective Date** (defaults to today).
5. Click **Save All Changes**.

That's it — the availability board on your website updates immediately.

---

## Step 5: Place Blocks on Your Pages

The quickest way is to let the plugin make the pages:

1. Go to **ProducerKit** and scroll to **Pages**.
2. Tick the ones you want. If one can't be ticked, it says what it needs first.
3. Click **Create pages**. They are drafts, so nobody sees them yet.
4. Click **Edit** beside each one, look it over, and publish it.
5. Check your menu. Some themes add new pages to it by themselves. If yours doesn't, click **Edit your menu** under the list.

Pages you already have are never changed, and a page you delete stays deleted unless you tick it again. **Home (starter)** doesn't replace your front page. To use it as one, publish it, then choose it under **Settings → Reading**.

**Pick a style**: also on the **ProducerKit** screen, **Style** sets how everything the plugin adds is drawn, across the whole site. **Standard** is softly rounded. **Professional** has square corners, thin lines and closer spacing. **Gallery** draws no boxes: a thin line above each card, larger pictures, open space, and a colored dot for what's available or sold. Click one, then **Save style**. Your theme still decides the colors and fonts, and you can still change a single block in its own settings.

You can also build a page yourself. Go to any page in the editor (or create a new one) and add blocks from the **ProducerKit** category:

### Homepage (recommended blocks)

- **Open or Closed Banner**: Shows open/closed with address, hours, and payment links.
  - Add the block, and it shows your main location. To show another, choose it in the sidebar.
  - Pick a layout: Banner (full-width), Compact (strip), or Card (centered).
  - Turn on "Auto-refresh" if you want it to update without page reload.

- **Availability Board**: Shows what's available this week.
  - Add the block, choose Grid or List layout.
  - The filters let visitors narrow by status or product type.
  - You can choose which statuses are shown by default, or limit the board to one **Product type**.

### Portfolio or Catalog Page

- **Product Grid**: Shows everything you make in a grid of photos, with a price and status under each.
  - Add the block, and it fills in from your catalog. Each photo comes from the item's **Featured image**.
  - Photos are cropped to a square, or shown whole if yours is a trade where the picture is the work, such as painting or comics. To switch, click any photo in the grid and choose **Whole picture** or **Default** under **Styles** in the block settings. One click changes them all.
  - Unlike the Availability Board, it includes items with no current status, so past work and one-offs stay on show. An item with no price or status simply leaves that line out.
  - To show one type only, open **Filters** in the block settings.
  - To drop the price or the status from every item, click it in the grid and delete it.
- **A button to your request form**, such as "Start a project", is at the end of the page if you made it from the dashboard. It shows on your site once a page with your **Request Form** is published, and finds that page by itself. To add it to another page, look under **Patterns → ProducerKit**. You can change what it says.
- **For part of a page**, such as your front page, open the inserter's **Patterns** tab and choose **ProducerKit**. The section there has a heading, your six newest items, and a link to the full page once you have published one.

### Events Page

- **Event List**: Shows events that are on now or still to come, with RSVP forms.
  - Add the block, toggle whether to show past events too.
  - To make a page for one kind of event, such as exhibitions, choose it under **Event type**.
  - RSVP forms appear automatically for events that have RSVPs enabled.

### Anywhere

For a **Product Card**, **Availability Badge** or **Event Card**, pick the item in the block. The location blocks don't need one: they show your main location, which is the first one you added that isn't a retailer, unless you pick another. In a template or a Query Loop, leave them all alone and each shows the item it's beside.

- **Event Card**: Feature a single event (like the next pizza night) on any page.
- **Product Card**: Highlight a specific product.
- **Location Info**: Show a location's details in a sidebar or footer.
- **Opening Hours**: Show your weekly schedule in a clean table format with today's row highlighted.
- **Availability Badge**: Show a single product's status inline in any post or page.
- **Open/Closed Switch**: A switch you can put on a private page, for opening your farm stand from a phone without the admin bar.

### Taking orders

- **Pre-Order Form**: Visitors reserve products for a pickup date. See *Payments, QR Codes, and Pre-Orders* above.
- **Request Form**: For things you make to order — a commission, an inquiry about bulk honey, a special order. Visitors describe what they want, you quote a price and a date, and they accept or decline from a link in their email. They can add links, and photos or PDFs if you switch on **Let them send files** in the block's settings. Needs the Commissions module. The form and its emails use your trade's own word for the job, so nobody is asked to "commission a piece" of honey.
  - **Some jobs need more than a description.** In the Visual Arts Studio trade, a customer who chooses **Website** is also asked which pages they need, whether it's new or a redesign, who will build it, and what they have already. None of it is required. Their answers are with the request, and in the email you get about it. If you don't design websites, delete **Website** from your product types and it's no longer offered.
  - **To change the budget choices**, go to your list of requests in the ProducerKit menu and open **Budget choices on your request form**, at the bottom. Type the amounts where one choice ends and the next begins. Websites have their own amounts, which start higher.
  - **To show a finished piece**, press **Add to** your catalog, such as **Add to Portfolio**, beside the completed request. It starts a draft with the type and material filled in, and leaves out the customer's name, what they wrote, their files and the price. Add your pictures and a title, and ask the customer before you publish it. You'll see the button if yours is a trade where a request ends in a piece of work, rather than an order of bread or a booking.

---

## Step 6: Create Your First Event

1. Go to **Calendar → Add New**. (Events live under Calendar — The Events Calendar owns that menu.)
2. **Title**: e.g., `Pizza Night — June 6`
3. Write a description in the editor.
4. In the sidebar, you'll see an **Event Details** panel:
   - **Start**: Pick a date and time using the date and time pickers.
   - **End**: Pick the end date and time. Defaults to the same day. For an exhibition or anything else that runs for days, choose its closing day; the card then shows both dates, such as `January 9 – February 6`.
   - **Location**: Select your farm stand (or another location) from the dropdown.
   - **Donation / Payment Link**: Your Venmo link for the event.
5. Expand the **RSVP Settings** panel to enable RSVPs:
   - **Enable RSVPs**: Toggle on. The form appears on the event's own page, and in the Event List and Event Card blocks.
   - **RSVP Cap**: Drag the slider to set a max (e.g., 30). Leave at 0 for unlimited.
   - **Button Label**: Custom text (e.g., `Count me in!`).
   - **Require an Email**: Toggle on when places are limited, so you can reach every guest if plans change, and they can cancel from their confirmation. Off, the email box is optional.
   - **Manually Close RSVPs**: Toggle on to stop taking RSVPs regardless of cap.

   Guests give a name and how many are coming. An email address is optional: those who leave one get a confirmation, with a link to cancel if their plans change.
6. Expand the **Event Info** panel:
   - **Cost / Donation Note**: e.g., `Donation-based — suggested $10/person`
   - **What to Bring**: e.g., `A side dish or dessert to share`
   - **Event Cancelled**: Toggle on if you need to cancel. A cancelled badge will appear.
7. Assign an **Event Type** in the right sidebar (Pizza Night, Potluck, etc.).
8. **Publish**.

The event will now appear in the Event List block and can be featured with an Event Card block.

**Tip**: The Events list table shows the event date, location, and RSVP count at a glance. Events sort by date automatically, so the next upcoming event is always at the top.

---

## Step 7: Set Up a Farmers Market

If you're also selling at a farmers market, create a second location:

1. **ProducerKit → Locations → Add New**
2. Title: the market's name, e.g. `Saturday Market`
3. Location Type: **Farmers Market**
4. Fill in the market's address and hours.
5. Set the season dates for the market season.
6. **Publish**.

You can now set availability per-location on the Availability page, and the board will show which products are available at which location.

---

## Step 8: Shops That Carry Your Goods

If a shop, feed store or co-op stocks what you make, add it as a location with
Location Type **Retailer**. The hours you enter are theirs, not yours — a
customer reading the page needs to know when *that shop* is open.

1. **ProducerKit → Locations → Add New**
2. Title: the shop's name, e.g. `Oil City Feed & Seed`
3. Location Type: **Retailer**
4. Fill in the shop's address and their opening hours.
5. **Publish**.

Then record what they have, the same way you would for your own farm stand:
**ProducerKit → Availability**, choosing that shop as the location.

Two pages update on their own once you do:

- **The shop's page** gains an "Available here" list — what is currently on
  their shelf, with your quantity note ("about 2 cases") and a *Running low*
  flag when you mark something Limited.
- **Each product's page** gains a "Where to find it" line naming every shop
  that has it, so someone wanting a jar today can tell which one to drive to.

Marking an item **Sold out** at a shop removes it from both lists, rather than
sending someone on a wasted trip. Leaving a row's location blank means
"available everywhere", and it shows on every shop's shelf.

Retailers do not need accounts. Nobody but you writes to this — you update it
from your own delivery notes.

---

## Daily Workflow Cheat Sheet

| Task | Where | How Often |
|------|-------|-----------|
| Open/close your farm stand | Admin bar dot (any page) | Every day you're open |
| Set a status message | Admin bar dot → the message box under your farm stand | As needed |
| Update availability | ProducerKit → Availability | Weekly (Saturday morning) |
| Update a shop's shelf after a delivery | ProducerKit → Availability | Each delivery |
| Add a new product | Catalog → Add New | As new crops/items come in |
| Bulk add products | ProducerKit → Product Import | Start of season |
| Create an event | Calendar → Add New | When planning events |
| Check RSVPs | Events list → RSVP column | Before each event |
| Check for content gaps | ProducerKit dashboard | Occasionally |

---

## Loading Sample Data (for Testing)

If you want to see how everything looks with example products, events, and availability before entering your real data:

1. Choose your **producer profile** first, so the examples match what you make.
2. Go to **ProducerKit** dashboard.
3. Click **Load Sample Data**.
4. Explore the blocks on your pages to see how they look.
5. When you're ready, click **Remove Sample Data** to clear it all out.

Sample content is labeled with amber "Sample" badges on the front end and a notice in the editor so you won't confuse it with real content.

---

## Tips

- **Featured images matter.** Products with photos look much better on the availability board. Even a quick phone photo of the arugula bed or a fresh loaf is great.
- **Keep excerpts short.** The excerpt field on products and events shows up in cards and lists. One sentence is perfect.
- **The admin bar toggle works on your phone.** Sign in to your site in your phone's browser, tap the red or green dot at the top of any page, then tap your farm stand to open or close it from the field.
- **Availability expires automatically.** If you set an expiration date on an availability entry, it drops off the board on its own. A daily cleanup job removes expired entries from the database.
- **"Copy Last Week" is your friend.** On the availability page, click Copy Last Week to pre-fill from current data, then adjust the few things that changed. Much faster than starting from scratch.
- **Events sort by date.** Upcoming events appear in chronological order. An event moves to the "Past" section once it ends, and stops taking RSVPs. If you give no end, that is midnight on the day it starts.
- **The sidebar panels save with the post.** All the Location, Product, and Event fields in the sidebar save when you click Update or Publish — no separate save button needed.
- **Admin columns save you time.** The list tables for Products, Events, and Locations show key info at a glance. Use the column headers to sort.
- **You'll get email notifications.** When someone RSVPs or your farm stand status is toggled, you'll get an email. To stop them, switch off **Notifications** in the Modules table on the ProducerKit dashboard. That stops the emails to your customers too, such as quotes and booking confirmations.
- **Export before you import.** If you're doing a bulk product update, export your current products first to get the CSV format, make changes in a spreadsheet, then re-import.

---

## Need Help?

If something isn't working right or you have ideas for improvements, open an issue on the plugin's GitHub repository.