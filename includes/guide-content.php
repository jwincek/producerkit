<?php
/**
 * Generated from docs/getting-started.tpl.md by bin/make-guide.js.
 * Do not edit by hand — edit the template and re-run the generator.
 *
 * The {{tokens}} are left unresolved on purpose. ProducerKit\Guide\render()
 * substitutes them against the trade the site actually chose, which is the
 * whole reason this is generated rather than written as a static page.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return [
	'source_hash' => 'c0f847abea707982e27f30e1d00d7a3b69d2df3fbcc5360534891e863c3fb52b',
	'html'        => <<<'PKITGUIDE'
<h1>Getting Started with ProducerKit</h1>
<p>Welcome! This guide walks you through setting up your website's tools — your {{place_lower}} status, availability board, events, and more. You don't need to know how to code. Everything here happens through the WordPress admin.</p>
<p>The examples below use <strong>{{trade}}</strong>'s words, because that is the trade this site is set up for. If you keep bees, throw pots, bake, print or record something else, do <strong>Step 1</strong> first — change the trade and this guide changes with it.</p>
<hr>
<h2>First Things First</h2>
<p>After the plugin is activated, you'll see a <strong>ProducerKit</strong> menu in your WordPress sidebar. Click it to see the dashboard — it shows how much content you have, your {{place_lower}}'s current status, and which parts of the plugin are switched on. You can switch off the ones you do not use, like pre-orders or made-to-order requests; it tells you what each is holding first, and never deletes anything. If anything needs attention (like products without photos or events without dates), a <strong>Needs Attention</strong> section will flag those items with direct links to fix them.</p>
<p>Two of the plugin's menus are named to stay out of the way of other plugins:
<strong>Catalog</strong> is your products (WooCommerce owns &quot;Products&quot;), and <strong>Calendar</strong> is
your events (The Events Calendar owns &quot;Events&quot;). Locations and Sources live
inside the <strong>ProducerKit</strong> menu.</p>
<hr>
<h2>Payments, QR Codes, and Pre-Orders</h2>
<p><strong>Payment options</strong>: edit a Location and open the <strong>Payment Options</strong> panel in the sidebar. Add links (Venmo, Cash App, PayPal, or a custom payment URL) and badges for other accepted payments (cash, check, SNAP/EBT, market vouchers). They appear in the Location Info block, your {{place_lower}} banner, and the location's page. With more than one location, the panel offers to copy the list from one you have already set up, so you do not type it twice.</p>
<p><strong>QR code</strong>: in the Location Info block's settings, turn on <strong>Show payment QR code</strong>. Visitors scan it to open your first payment link — and if you print the page, the code enlarges for use as a sign.</p>
<p><strong>Pre-orders</strong>: add the <strong>Pre-Order Form</strong> block to a page. Visitors pick products and a pickup date and pay when they collect. Manage orders under <strong>ProducerKit → Pre-Orders</strong>: confirm them, mark them ready (the customer gets an email if they left one), and mark them picked up. Sold-out products are hidden from the form automatically. So is anything with no price, unless you've marked it available, limited or abundant, so finished work you only want to show isn't offered. Pickup dates respect the location's weekly schedule and season, and you can block specific dates (holidays, closures) under <strong>Schedule &amp; Season → Closed Dates</strong> when editing the location.</p>
<p><strong>Taking money up front</strong>: by default a pre-order is a reservation and nothing is charged. If you use WooCommerce, you can mark a product to take a <strong>deposit</strong> or the <strong>full price</strong> when someone orders it. First go to <strong>ProducerKit</strong> and press <strong>Switch on</strong> beside <strong>WooCommerce Settlement</strong> in the <strong>Modules</strong> table; it starts off. WooCommerce also needs an online payment method switched on, under <strong>WooCommerce → Settings → Payments</strong>. Cash on delivery doesn't count. Then open the <strong>Pre-Order Payment</strong> panel when editing that product, and give it one clear price, like &quot;$40&quot;. A $50 deposit on a nucleus colony takes $100 for two and leaves $300 for pickup; anything else in the same order still asks for nothing.</p>
<p>The customer goes on to the payment page as they order, and gets the link by email too. Paying confirms the order. Until then it says &quot;not paid&quot; under <strong>ProducerKit → Pre-Orders</strong> and stays off the harvest list, unless you confirm it yourself. The balance is yours to collect either way: press <strong>Email payment link</strong>, or take it at the table and press <strong>Paid in person</strong>. If somebody cancels after paying, you get an email. Nothing is refunded for you; do that in WooCommerce.</p>
<p><strong>Quotes</strong>: when you send a quote, <strong>Up front</strong> says how much of the price you want when it's accepted. Put 100% for the full price, 50% for half, 0 for nothing until the piece is finished, or choose an amount instead of a percentage. The line below shows what that comes to, and the customer sees the same terms before they accept.</p>
<p>For a longer job, press <strong>Add a payment in between</strong>. Say when it's due, such as &quot;When the design is approved&quot;, and how much it is. You can add up to four, and whatever they leave is due when the piece is finished. Ask for each one when it's time, with <strong>Email payment link</strong> on the request. The next time you press the button, it offers what you typed last.</p>
<p>If your WooCommerce shop charges tax, each quote has a <strong>Charge sales tax</strong> box. Untick it for a job that isn't taxed, and the customer pays exactly what the quote says. Which jobs are taxed depends on where you sell, so ask your state or an accountant.</p>
<p>Open <strong>What the price covers</strong> to add what is included, how many rounds of changes, how the work can be used, and a note. All of it is optional. The customer sees it before accepting, and it stays on the request for both of you.</p>
<p>With <strong>WooCommerce Settlement</strong> switched on, somebody who accepts goes on to pay that amount, and gets the link by email too. Paying moves the request to <strong>In progress</strong>. When you press <strong>Complete</strong>, they are emailed a link for everything they still owe. What they have paid is on the same screen where you send quotes, with the same two buttons. If the customer said yes on the phone, press <strong>Accepted</strong> yourself, then <strong>Email payment link</strong>. Without WooCommerce, the customer is told the terms and that you will be in touch about payment.</p>
<p><strong>Selling online</strong>: pre-orders are for pickup. To sell something you ship, or that comes in sizes, set it up as a WooCommerce product first, with its sizes, prices, stock and shipping. With <strong>WooCommerce Settlement</strong> switched on, edit the product in ProducerKit, open the <strong>Online Shop</strong> panel and choose the WooCommerce product under <strong>Sold as</strong>. Its page then shows the shop's price and a <strong>Buy online</strong> button, and &quot;Sold out online&quot; once it's gone. Change the price in WooCommerce and it changes everywhere.</p>
<p>After the first one, you needn't set each product up by hand. In the same panel, under <strong>Copy sizes and prices from</strong>, choose a WooCommerce product that already has the right ones, and press <strong>Create shop product</strong>. You get a draft with this product's name, picture and text. Check it, enter how many you have if you count stock, and publish it in WooCommerce to put it on sale.</p>
<p>To do many at once, open your catalog list, tick the ones you want, and choose <strong>Create shop products</strong> under <strong>Bulk actions</strong>. Each is copied from your newest shop product of the same type. Set up one of each type by hand first, such as one print and one set of cards. Anything of a type that isn't in your shop yet gets only its own price. Then, in WooCommerce, you can tick the drafts and publish them together with <strong>Bulk actions → Edit</strong>.</p>
<p><strong>Limited editions</strong>: if only so many will ever be made, WooCommerce can sell them and ProducerKit numbers them. Edit the WooCommerce product. If each size is an edition of its own, open that size under <strong>Variations</strong>; if one edition covers every size, or there is only one, open <strong>Inventory</strong>. Put how many there will be under <strong>Limited edition of</strong>. Each one sold gets the next number, which you and the buyer both see on the order.</p>
<p>If you have sold some already, or are keeping a few, list them under <strong>Numbers already gone</strong>, such as 1-7, 12. To give a buyer a particular number, open their order, press <strong>Change the number</strong> and then <strong>Update</strong>. <strong>Print certificate</strong>, on the order, makes a page to sign and send along. Decide the size before the first one sells, because it can't change after that.</p>
<p>A product with sizes is left off the pre-order form, because the form has no way to ask which one.</p>
<p><strong>Making what you've sold online</strong>: <strong>ProducerKit → Make List</strong> adds up your paid WooCommerce orders by product and size, so you can make a whole batch at once. If you print for a living it's called the <strong>Print List</strong>. Enter how many you've done and press <strong>Mark as made</strong>; the oldest orders are filled first. They stay in a second table until you mark the order <strong>Completed</strong> in WooCommerce, which is also what takes it off the page. If one is spoiled, press <strong>Make again</strong>. For something you never make to order, such as an original, press <strong>Leave off this list</strong>.</p>
<p><strong>Harvest list</strong>: on the Pre-Orders screen, click <strong>Harvest List</strong> for per-pickup-date totals of everything to have ready — print it and take it to the field.</p>
<p><strong>Price Sheet</strong>: under <strong>ProducerKit → Price Sheet</strong>, print what's for sale with prices, your hours, payment options, and a payment QR code — the sign for your {{place_lower}}. If you sell from a stand, it lists what you've marked available today. For any other trade, it also lists everything with a price until it's sold out.</p>
<hr>
<h2>Step 1: Choose Your Trade</h2>
<p>Do this before anything else. It is a short list to tick, and it decides what
the rest of the plugin calls things.</p>
<ol>
<li>Go to <strong>ProducerKit → Producer Profile</strong>.</li>
<li>Tick what you make, more than one if you like — Farm, Bakery,
Beekeeping, Pottery, Woodworking, Jewelry, Leather, Fiber Arts, Metalwork,
Screen Printing, Painting &amp; Drawing, Visual Arts Studio, Taxidermy, Author,
Comics, Musician, or General.</li>
<li>Save.</li>
</ol>
<p>Everything downstream follows from it. Where a farm records a <strong>{{source_field}}</strong> and <strong>Milling / Process Notes</strong>, a beekeeper records an <strong>Apiary</strong> and
<strong>Extraction Notes</strong>, and a musician a <strong>Label</strong> and <strong>Mastering Notes</strong> — the
same three questions, in each trade's own words. The optional product fields
only exist for trades that asked for them, so a farm never sees them at all
and a potter gets <strong>Clay Body</strong>, <strong>Glaze</strong> and <strong>Firing Method</strong>. Even the word for a made-to-order request changes: a potter takes
a <strong>Commission</strong>, a beekeeper answers an <strong>Inquiry</strong>, a grower takes a
<strong>{{requests}}</strong>.</p>
<p>You can change it later and nothing is lost — switching a profile off leaves
its terms in the database — but picking it now saves renaming things around
work you have already typed.</p>
<p><strong>More than one trade on one site?</strong> You can turn on several. The fields
combine, and further down the same screen each person can pick which trade's
wording <em>they</em> read — so a farm that also bakes can have one of you reading
Milling Notes and the other reading Baking Notes.</p>
<p>Once you have chosen, the plugin adds default terms for your trade — for {{trade}} that is {{product_types_label}} ({{product_types}}), Seasons (Spring, Summer, Fall, Winter), and {{event_types_label}} ({{event_types}}). You can use these as they are, rename them, or delete the ones you don't need.</p>
<hr>
<hr>
<h2>Step 2: Set Up Where You Sell</h2>
<p>Your {{place_lower}} needs to exist as a Location in WordPress before you can show when it's open.</p>
<ol>
<li>Go to <strong>ProducerKit → Locations</strong>, then <strong>Add New</strong>.</li>
<li><strong>Title</strong>: <code>{{place}}</code> (or whatever you call it).</li>
<li>In the post editor sidebar, you'll see a <strong>Location Details</strong> panel with proper form fields:
<ul>
<li><strong>Location Type</strong>: Pick the nearest match. <strong>Farm Stand</strong> and <strong>Studio or Workshop</strong> are the ones you open and close yourself, so they get a button in the admin bar.</li>
<li><strong>Address</strong>: <code>123 Farm Road, Yourtown, ST 00000</code></li>
<li><strong>Hours</strong>: <code>Saturdays 1:00 – 4:00 PM, May – December</code></li>
<li><strong>Venmo Handle</strong>: Your Venmo username (without the @). A payment link is generated automatically.</li>
<li><strong>Latitude / Longitude</strong>: Optional. Used for map links.</li>
<li><strong>Currently Open</strong>: Toggle this on when your {{place_lower}} is open.</li>
<li><strong>Status Message</strong>: Optional message like &quot;Back at 2 PM&quot; shown alongside the open/closed badge.</li>
</ul>
</li>
<li>Expand the <strong>Schedule &amp; Season</strong> panel:
<ul>
<li><strong>Season Start / End</strong>: Pick your dates with the date pickers. Leave blank if open year-round.</li>
<li><strong>Auto-toggle from schedule</strong>: Turn this on if you want your {{place_lower}} to automatically open and close on schedule.</li>
<li><strong>Weekly Schedule</strong>: Click <strong>Add Day</strong> to set your {{place_lower}} hours. Pick the day, set open and close times. Add as many days as you need. The × button removes a day.</li>
</ul>
</li>
<li><strong>Publish</strong> the location.</li>
</ol>
<p>You should now see a green or red dot in the admin bar at the top of every page — that's your {{place_lower}} toggle. Open it, pick your {{place_lower}}, and open or close it from anywhere.</p>
<hr>
<h2>Step 3: Add Your {{products}}</h2>
<p>Products are everything you sell — produce, bread, baked goods, seedlings, pantry items.</p>
<ol>
<li>Go to <strong>Catalog → Add New</strong>. (Your products live under Catalog, not Products — WooCommerce owns that menu.)</li>
<li><strong>Title</strong>: The product name (e.g., <code>Arugula</code>, <code>Country Sourdough</code>).</li>
<li>Add a <strong>Featured Image</strong> — this shows up on the availability board.</li>
<li>In the sidebar, you'll see a <strong>Product Details</strong> panel:
<ul>
<li><strong>Price</strong>: Whatever you want to display (e.g., <code>$4</code>, <code>$12</code>, <code>Donation</code>).</li>
<li><strong>Unit of Sale</strong>: Pick from the dropdown (bunch, loaf, pint, pound, etc.) or choose &quot;other&quot; to type a custom unit.</li>
<li><strong>{{notes_field}}</strong>: A short note shown to visitors (e.g., <code>No-till, heirloom variety</code>).</li>
</ul>
</li>
<li>If this product came from somewhere worth naming — a partner farm, a mill, a tannery, a particular hive — expand the <strong>Sources</strong> panel to link it. Create sources first under <strong>ProducerKit → Sources</strong>: each one records who it came from, where, and what was done to it in between, in your trade's own words.</li>
<li>In the right sidebar, assign a <strong>Product Type</strong> (Produce, Bread, Baked Good, Pantry Good, Seedling).</li>
<li>Assign <strong>Seasons</strong> (Spring, Summer, Fall, Winter) for when this product is typically available.</li>
<li><strong>Publish</strong>.</li>
</ol>
<p>Repeat for each product. Don't worry about getting them all in at once — you can add more throughout the season.</p>
<p><strong>Tip</strong>: The Products list table shows price and availability status at a glance. You can sort by price.</p>
<p><strong>Bulk import</strong>: If you have many products to add at once, go to <strong>ProducerKit → Product Import</strong>. Export your existing products to get a CSV file, or make one with the columns listed on the page, edit it in a spreadsheet, and upload it to create or update products in bulk. The export is for editing, not a backup: it leaves out the full description and the details your trade adds. Leave a column out and products you already have keep what's there, so a sheet of titles and prices changes only the prices. This needs an Editor or Administrator account.</p>
<hr>
<h2>Step 4: Update Weekly Availability</h2>
<p>This is the task you'll do most often — probably every Saturday morning.</p>
<ol>
<li>Go to <strong>ProducerKit → Availability</strong> in the sidebar.</li>
<li>You'll see all your products in a table with thumbnails and prices. For each one:
<ul>
<li>Pick a <strong>Status</strong>: Abundant, Available, Limited, Sold Out, or leave it blank (not listed).</li>
<li>Add a <strong>Quantity Note</strong> if helpful (e.g., <code>~3 bunches left</code>, <code>Last 2 loaves</code>).</li>
</ul>
</li>
<li><strong>Shortcut</strong>: Click <strong>Copy Last Week</strong> to pre-fill from your current availability. Then just adjust the few things that changed.</li>
<li>Set the <strong>Effective Date</strong> (defaults to today).</li>
<li>Click <strong>Save All Changes</strong>.</li>
</ol>
<p>That's it — the availability board on your website updates immediately.</p>
<hr>
<h2>Step 5: Place Blocks on Your Pages</h2>
<p>The quickest way is to let the plugin make the pages:</p>
<ol>
<li>Go to <strong>ProducerKit</strong> and scroll to <strong>Pages</strong>.</li>
<li>Tick the ones you want. If one can't be ticked, it says what it needs first.</li>
<li>Click <strong>Create pages</strong>. They are drafts, so nobody sees them yet.</li>
<li>Click <strong>Edit</strong> beside each one, look it over, and publish it.</li>
<li>Check your menu. Some themes add new pages to it by themselves. If yours doesn't, click <strong>Edit your menu</strong> under the list.</li>
</ol>
<p>Pages you already have are never changed, and a page you delete stays deleted unless you tick it again. <strong>Home (starter)</strong> doesn't replace your front page. To use it as one, publish it, then choose it under <strong>Settings → Reading</strong>.</p>
<p><strong>Pick a style</strong>: also on the <strong>ProducerKit</strong> screen, <strong>Style</strong> sets how everything the plugin adds is drawn, across the whole site. <strong>Standard</strong> is softly rounded. <strong>Professional</strong> has square corners, thin lines and closer spacing. <strong>Gallery</strong> draws no boxes: a thin line above each card, larger pictures, open space, and a colored dot for what's available or sold. Click one, then <strong>Save style</strong>. Your theme still decides the colors and fonts, and you can still change a single block in its own settings.</p>
<p>You can also build a page yourself. Go to any page in the editor (or create a new one) and add blocks from the <strong>ProducerKit</strong> category:</p>
<h3>Homepage (recommended blocks)</h3>
<ul>
<li>
<p><strong>Open or Closed Banner</strong>: Shows open/closed with address, hours, and payment links.</p>
<ul>
<li>Add the block, and it shows your main location. To show another, choose it in the sidebar.</li>
<li>Pick a layout: Banner (full-width), Compact (strip), or Card (centered).</li>
<li>Turn on &quot;Auto-refresh&quot; if you want it to update without page reload.</li>
</ul>
</li>
<li>
<p><strong>Availability Board</strong>: Shows what's available this week.</p>
<ul>
<li>Add the block, choose Grid or List layout.</li>
<li>The filters let visitors narrow by status or product type.</li>
<li>You can choose which statuses are shown by default, or limit the board to one <strong>Product type</strong>.</li>
</ul>
</li>
</ul>
<h3>Portfolio or Catalog Page</h3>
<ul>
<li><strong>Product Grid</strong>: Shows everything you make in a grid of photos, with a price and status under each.
<ul>
<li>Add the block, and it fills in from your catalog. Each photo comes from the item's <strong>Featured image</strong>.</li>
<li>Photos are cropped to a square, or shown whole if yours is a trade where the picture is the work, such as painting or comics. To switch, click any photo in the grid and choose <strong>Whole picture</strong> or <strong>Default</strong> under <strong>Styles</strong> in the block settings. One click changes them all.</li>
<li>Unlike the Availability Board, it includes items with no current status, so past work and one-offs stay on show. An item with no price or status simply leaves that line out.</li>
<li>To show one type only, open <strong>Filters</strong> in the block settings.</li>
<li>To drop the price or the status from every item, click it in the grid and delete it.</li>
</ul>
</li>
<li><strong>A button to your request form</strong>, such as &quot;Start a project&quot;, is at the end of the page if you made it from the dashboard. It shows on your site once a page with your <strong>Request Form</strong> is published, and finds that page by itself. To add it to another page, look under <strong>Patterns → ProducerKit</strong>. You can change what it says.</li>
<li><strong>For part of a page</strong>, such as your front page, open the inserter's <strong>Patterns</strong> tab and choose <strong>ProducerKit</strong>. The section there has a heading, your six newest items, and a link to the full page once you have published one.</li>
</ul>
<h3>Events Page</h3>
<ul>
<li><strong>Event List</strong>: Shows events that are on now or still to come, with RSVP forms.
<ul>
<li>Add the block, toggle whether to show past events too.</li>
<li>To make a page for one kind of event, such as exhibitions, choose it under <strong>Event type</strong>.</li>
<li>RSVP forms appear automatically for events that have RSVPs enabled.</li>
</ul>
</li>
</ul>
<h3>Anywhere</h3>
<p>For a <strong>Product Card</strong>, <strong>Availability Badge</strong> or <strong>Event Card</strong>, pick the item in the block. The location blocks don't need one: they show your main location, which is the first one you added that isn't a retailer, unless you pick another. In a template or a Query Loop, leave them all alone and each shows the item it's beside.</p>
<ul>
<li><strong>Event Card</strong>: Feature a single event (like the next pizza night) on any page.</li>
<li><strong>Product Card</strong>: Highlight a specific product.</li>
<li><strong>Location Info</strong>: Show a location's details in a sidebar or footer.</li>
<li><strong>Opening Hours</strong>: Show your weekly schedule in a clean table format with today's row highlighted.</li>
<li><strong>Availability Badge</strong>: Show a single product's status inline in any post or page.</li>
<li><strong>Open/Closed Switch</strong>: A switch you can put on a private page, for opening your {{place_lower}} from a phone without the admin bar.</li>
</ul>
<h3>Taking orders</h3>
<ul>
<li><strong>Pre-Order Form</strong>: Visitors reserve products for a pickup date. See <em>Payments, QR Codes, and Pre-Orders</em> above.</li>
<li><strong>Request Form</strong>: For things you make to order — a commission, an inquiry about bulk honey, a special order. Visitors describe what they want, you quote a price and a date, and they accept or decline from a link in their email. They can add links, and photos or PDFs if you switch on <strong>Let them send files</strong> in the block's settings. Needs the Commissions module. The form and its emails use your trade's own word for the job, so nobody is asked to &quot;commission a piece&quot; of honey.
<ul>
<li><strong>Some jobs need more than a description.</strong> In the Visual Arts Studio trade, a customer who chooses <strong>Website</strong> is also asked which pages they need, whether it's new or a redesign, who will build it, and what they have already. None of it is required. Their answers are with the request, and in the email you get about it. If you don't design websites, delete <strong>Website</strong> from your product types and it's no longer offered.</li>
<li><strong>To change the budget choices</strong>, go to your list of requests in the ProducerKit menu and open <strong>Budget choices on your request form</strong>, at the bottom. Type the amounts where one choice ends and the next begins. Websites have their own amounts, which start higher.</li>
<li><strong>To show a finished piece</strong>, press <strong>Add to</strong> your catalog, such as <strong>Add to Portfolio</strong>, beside the completed request. It starts a draft with the type and material filled in, and leaves out the customer's name, what they wrote, their files and the price. Add your pictures and a title, and ask the customer before you publish it. You'll see the button if yours is a trade where a request ends in a piece of work, rather than an order of bread or a booking.</li>
</ul>
</li>
</ul>
<hr>
<h2>Step 6: Create Your First Event</h2>
<ol>
<li>
<p>Go to <strong>Calendar → Add New</strong>. (Events live under Calendar — The Events Calendar owns that menu.)</p>
</li>
<li>
<p><strong>Title</strong>: e.g., <code>Pizza Night — June 6</code></p>
</li>
<li>
<p>Write a description in the editor.</p>
</li>
<li>
<p>In the sidebar, you'll see an <strong>Event Details</strong> panel:</p>
<ul>
<li><strong>Start</strong>: Pick a date and time using the date and time pickers.</li>
<li><strong>End</strong>: Pick the end date and time. Defaults to the same day. For an exhibition or anything else that runs for days, choose its closing day; the card then shows both dates, such as <code>January 9 – February 6</code>.</li>
<li><strong>Location</strong>: Select your {{place_lower}} (or another location) from the dropdown.</li>
<li><strong>Donation / Payment Link</strong>: Your Venmo link for the event.</li>
</ul>
</li>
<li>
<p>Expand the <strong>RSVP Settings</strong> panel to enable RSVPs:</p>
<ul>
<li><strong>Enable RSVPs</strong>: Toggle on. The form appears on the event's own page, and in the Event List and Event Card blocks.</li>
<li><strong>RSVP Cap</strong>: Drag the slider to set a max (e.g., 30). Leave at 0 for unlimited.</li>
<li><strong>Button Label</strong>: Custom text (e.g., <code>Count me in!</code>).</li>
<li><strong>Require an Email</strong>: Toggle on when places are limited, so you can reach every guest if plans change, and they can cancel from their confirmation. Off, the email box is optional.</li>
<li><strong>Manually Close RSVPs</strong>: Toggle on to stop taking RSVPs regardless of cap.</li>
</ul>
<p>Guests give a name and how many are coming. An email address is optional: those who leave one get a confirmation, with a link to cancel if their plans change.</p>
</li>
<li>
<p>Expand the <strong>Event Info</strong> panel:</p>
<ul>
<li><strong>Cost / Donation Note</strong>: e.g., <code>Donation-based — suggested $10/person</code></li>
<li><strong>What to Bring</strong>: e.g., <code>A side dish or dessert to share</code></li>
<li><strong>Event Cancelled</strong>: Toggle on if you need to cancel. A cancelled badge will appear.</li>
</ul>
</li>
<li>
<p>Assign an <strong>Event Type</strong> in the right sidebar (Pizza Night, Potluck, etc.).</p>
</li>
<li>
<p><strong>Publish</strong>.</p>
</li>
</ol>
<p>The event will now appear in the Event List block and can be featured with an Event Card block.</p>
<p><strong>Tip</strong>: The Events list table shows the event date, location, and RSVP count at a glance. Events sort by date automatically, so the next upcoming event is always at the top.</p>
<hr>
<h2>Step 7: Set Up a Farmers Market</h2>
<p>If you're also selling at a farmers market, create a second location:</p>
<ol>
<li><strong>ProducerKit → Locations → Add New</strong></li>
<li>Title: the market's name, e.g. <code>Saturday Market</code></li>
<li>Location Type: <strong>Farmers Market</strong></li>
<li>Fill in the market's address and hours.</li>
<li>Set the season dates for the market season.</li>
<li><strong>Publish</strong>.</li>
</ol>
<p>You can now set availability per-location on the Availability page, and the board will show which products are available at which location.</p>
<hr>
<h2>Step 8: Shops That Carry Your Goods</h2>
<p>If a shop, feed store or co-op stocks what you make, add it as a location with
Location Type <strong>Retailer</strong>. The hours you enter are theirs, not yours — a
customer reading the page needs to know when <em>that shop</em> is open.</p>
<ol>
<li><strong>ProducerKit → Locations → Add New</strong></li>
<li>Title: the shop's name, e.g. <code>Oil City Feed &amp; Seed</code></li>
<li>Location Type: <strong>Retailer</strong></li>
<li>Fill in the shop's address and their opening hours.</li>
<li><strong>Publish</strong>.</li>
</ol>
<p>Then record what they have, the same way you would for your own {{place_lower}}:
<strong>ProducerKit → Availability</strong>, choosing that shop as the location.</p>
<p>Two pages update on their own once you do:</p>
<ul>
<li><strong>The shop's page</strong> gains an &quot;Available here&quot; list — what is currently on
their shelf, with your quantity note (&quot;about 2 cases&quot;) and a <em>Running low</em>
flag when you mark something Limited.</li>
<li><strong>Each product's page</strong> gains a &quot;Where to find it&quot; line naming every shop
that has it, so someone wanting a jar today can tell which one to drive to.</li>
</ul>
<p>Marking an item <strong>Sold out</strong> at a shop removes it from both lists, rather than
sending someone on a wasted trip. Leaving a row's location blank means
&quot;available everywhere&quot;, and it shows on every shop's shelf.</p>
<p>Retailers do not need accounts. Nobody but you writes to this — you update it
from your own delivery notes.</p>
<hr>
<h2>Daily Workflow Cheat Sheet</h2>
<table>
<thead>
<tr>
<th>Task</th>
<th>Where</th>
<th>How Often</th>
</tr>
</thead>
<tbody>
<tr>
<td>Open/close your {{place_lower}}</td>
<td>Admin bar dot (any page)</td>
<td>Every day you're open</td>
</tr>
<tr>
<td>Set a status message</td>
<td>Admin bar dot → the message box under your {{place_lower}}</td>
<td>As needed</td>
</tr>
<tr>
<td>Update availability</td>
<td>ProducerKit → Availability</td>
<td>Weekly (Saturday morning)</td>
</tr>
<tr>
<td>Update a shop's shelf after a delivery</td>
<td>ProducerKit → Availability</td>
<td>Each delivery</td>
</tr>
<tr>
<td>Add a new product</td>
<td>Catalog → Add New</td>
<td>As new crops/items come in</td>
</tr>
<tr>
<td>Bulk add products</td>
<td>ProducerKit → Product Import</td>
<td>Start of season</td>
</tr>
<tr>
<td>Create an event</td>
<td>Calendar → Add New</td>
<td>When planning events</td>
</tr>
<tr>
<td>Check RSVPs</td>
<td>Events list → RSVP column</td>
<td>Before each event</td>
</tr>
<tr>
<td>Check for content gaps</td>
<td>ProducerKit dashboard</td>
<td>Occasionally</td>
</tr>
</tbody>
</table>
<hr>
<h2>Loading Sample Data (for Testing)</h2>
<p>If you want to see how everything looks with example products, events, and availability before entering your real data:</p>
<ol>
<li>Choose your <strong>producer profile</strong> first, so the examples match what you make.</li>
<li>Go to <strong>ProducerKit</strong> dashboard.</li>
<li>Click <strong>Load Sample Data</strong>.</li>
<li>Explore the blocks on your pages to see how they look.</li>
<li>When you're ready, click <strong>Remove Sample Data</strong> to clear it all out.</li>
</ol>
<p>Sample content is labeled with amber &quot;Sample&quot; badges on the front end and a notice in the editor so you won't confuse it with real content.</p>
<hr>
<h2>Tips</h2>
<ul>
<li><strong>Featured images matter.</strong> Products with photos look much better on the availability board. Even a quick phone photo of the arugula bed or a fresh loaf is great.</li>
<li><strong>Keep excerpts short.</strong> The excerpt field on products and events shows up in cards and lists. One sentence is perfect.</li>
<li><strong>The admin bar toggle works on your phone.</strong> Sign in to your site in your phone's browser, tap the red or green dot at the top of any page, then tap your {{place_lower}} to open or close it from the field.</li>
<li><strong>Availability expires automatically.</strong> If you set an expiration date on an availability entry, it drops off the board on its own. A daily cleanup job removes expired entries from the database.</li>
<li><strong>&quot;Copy Last Week&quot; is your friend.</strong> On the availability page, click Copy Last Week to pre-fill from current data, then adjust the few things that changed. Much faster than starting from scratch.</li>
<li><strong>Events sort by date.</strong> Upcoming events appear in chronological order. An event moves to the &quot;Past&quot; section once it ends, and stops taking RSVPs. If you give no end, that is midnight on the day it starts.</li>
<li><strong>The sidebar panels save with the post.</strong> All the Location, Product, and Event fields in the sidebar save when you click Update or Publish — no separate save button needed.</li>
<li><strong>Admin columns save you time.</strong> The list tables for Products, Events, and Locations show key info at a glance. Use the column headers to sort.</li>
<li><strong>You'll get email notifications.</strong> When someone RSVPs or your {{place_lower}} status is toggled, you'll get an email. To stop them, switch off <strong>Notifications</strong> in the Modules table on the ProducerKit dashboard. That stops the emails to your customers too, such as quotes and booking confirmations.</li>
<li><strong>Export before you import.</strong> If you're doing a bulk product update, export your current products first to get the CSV format, make changes in a spreadsheet, then re-import.</li>
</ul>
<hr>
<h2>Need Help?</h2>
<p>If something isn't working right or you have ideas for improvements, open an issue on the plugin's GitHub repository.</p>
PKITGUIDE,
];
