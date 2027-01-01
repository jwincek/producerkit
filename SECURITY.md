# Security policy

## Reporting a vulnerability

Please report security problems privately, through GitHub:
**[Report a vulnerability](https://github.com/jwincek/producerkit/security/advisories/new)**
(the Security tab of this repository). Please do not open a public issue, pull
request or forum post for anything that could put a site or its customers at
risk before it is fixed.

A useful report says:

- the plugin version, the WordPress and PHP versions, and WooCommerce's if
  its module is on;
- what an attacker can do, and what they need first (logged out, a subscriber
  account, a contributor or author);
- steps to reproduce it, ideally on a fresh install with only this plugin
  active.

Reports are handled by the maintainer. You will be credited in the advisory
and the changelog unless you would rather not be. ProducerKit is not yet
listed on WordPress.org. Once it is, the WordPress.org Plugins Team can be
reached at plugins@wordpress.org if you hear nothing after a reasonable time.

## Supported versions

Only the latest release receives security fixes. Updating is the fix.

## What is public by design

Some things are readable by anyone on purpose, and are not vulnerabilities in
themselves:

- **Published products, sources, locations and events**, on their pages,
  through the `producerkit/v1` REST routes that list them (the availability
  board, product sources, event details, upcoming and past events, and which
  locations are open) and through the read abilities. Password-protected ones
  are not, and a form on one asks for its password.
- **Location details**: whether a location is open, its schedule, season, address
  and hours, and the payment handle the producer entered, which is there to be
  seen.
- **RSVP totals**: the headcount and the spots left, never who is coming.
- **The forms anyone can send**: RSVPs, pre-orders and commission requests.
  Each one gives the sender a private link. The link is the key to that one
  submission: whoever holds it can see it, cancel it or answer its quote,
  depending on the form, the way an emailed reservation link works.

What should **not** be public, and is worth reporting if you find a way to it:

- the name, email, phone number or notes on anyone's RSVP, pre-order or
  commission request, except to whoever holds its private link and to users
  the site lets manage them;
- a file attached to a commission request, which only users who may read
  requests can open;
- a submission's private link, or a way to guess one;
- anything about a draft, private or password-protected product, source,
  event or location, without its password;
- any write action (settings, availability, opening or closing a location, imports, quotes,
  changing a submission's status) without the matching capability and nonce.

## Out of scope

- Problems in WooCommerce itself, or in a payment service the payment links
  point to: please report those to their developers. This plugin hands
  payments to WooCommerce or to the producer's own payment links, and never
  sees card details.
- WordPress core and other plugins: report those to their own projects. For
  WordPress core, that is the
  [WordPress HackerOne program](https://hackerone.com/wordpress).
