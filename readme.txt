=== AutoSeoPro.ai ===
Contributors: clawstechnologies
Tags: seo, ai content, structured data, redirects, publishing
Requires at least: 5.7
Tested up to: 7.1
Requires PHP: 7.2
Stable tag: 1.24.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect your site to AutoSeoPro.ai for one-click AI SEO publishing, on-site fixes (alt text, redirects, structured data) and AI-crawler reporting.

== Description ==

AutoSeoPro.ai is the WordPress side of the AutoSeoPro.ai service. Once you connect the site to your own AutoSeoPro.ai account, articles you write and approve there are published to your site automatically, with their SEO title, description and structured data.

What the plugin does after you connect it:

* Publishes approved articles as posts (or drafts, or scheduled posts) with their SEO metadata and JSON-LD structured data.
* Applies on-site fixes you approve in your AutoSeoPro.ai account: image alt text, SEO titles and descriptions for pages, products and categories, 301 redirects for broken links, social sharing tags, FAQ markup and an llms.txt file.
* Offers a list of features on its settings screen. Every one is off until you switch it on, and only you can switch it: nothing is locked and AutoSeoPro.ai cannot turn a feature on or off.
* If you switch them on: counts visits from AI assistants and search crawlers (counts per day and page only, no visitor data), counts pages that return 404, takes basic page-speed measurements and counts leads by source (daily totals only).
* Clears the page cache of the common caching plugins after it changes a page.

Nothing is sent to AutoSeoPro.ai until you connect the site with your own account, and you can disconnect at any time from the plugin's settings screen.

== External services ==

This plugin is a connector for the AutoSeoPro.ai service (https://autoseopro.ai). It does nothing on its own: it talks to https://autoseopro.ai only after the site owner has connected the site, either by pasting a connection code or by using the Connect button on the plugin's settings screen. Before that, the plugin makes no requests and sends nothing. Visitor-related counters (404 paths, page-speed measurements, AI-crawler visits, lead sources) are off until you switch them on in the plugin settings.

What is sent, and when:

* When you connect the site (once, when you click Connect or paste a code): your WordPress administrator user name, the site address and the connection code. No WordPress password of any kind is created, stored or sent.
* What AutoSeoPro.ai can and cannot do on your site afterwards: it sends the plugin signed requests (a signature made with a per-site key, valid for five minutes, usable once). A signed request is only proof that AutoSeoPro.ai sent it: nobody is logged in and no WordPress user is impersonated. While it runs, the plugin allows content work only: reading and writing posts, pages, public custom post types, media, categories, tags and other public taxonomies, and the SEO fields, alt text, structured data and internal links of those items. It cannot install, activate, update or delete plugins or themes, cannot read, create or change users, cannot change WordPress settings or menus, and cannot run code. Disconnecting stops all of it.
* While the site is connected, about every 15 minutes, to fetch the articles and settings you approved: the site address, the connection token, the plugin version, a hash of the redirect list, the time the llms.txt file was last built, the posts the plugin scheduled, and what this plugin version can do.
* Only if you switched "Share site changes with AutoSeoPro.ai" on in the plugin settings (it is off by default), with that same check: the changes made on this site since the last check, so the service can recheck the pages involved. That is the address of a page or post that was published, updated or taken down; the name of a theme or plugin that was activated, deactivated, switched or updated; that WordPress itself was updated; that a menu, the widgets or the Customizer were saved; each with its time. It also sends the names (never settings or content) of the active caching and security plugins. It never sends who made a change. Switching it off deletes the list that was not sent yet.
* After each publish: the article id, the new post id and address, and the status or error message.
* When a post the plugin created is published, scheduled or changes address in WordPress: the article id, the post id and address.
* Once a day, only for the features you switched on: addresses that returned 404 with hit counts (and the referring site name), page-speed measurements, lead counts by source and landing page, and image-optimisation counts.
* Once a day, only if you switched Lead counts by source on and WooCommerce is active: the number of orders and the order revenue total with its currency, grouped by day, channel (for example organic search, paid or direct), landing page path and referrer or ad platform name. No customer names, addresses, e-mail addresses, order contents or IP addresses are sent.
* Once a day, only if you switched AI-crawler counting on: counts of visits per day by crawler (for example GPTBot or ClaudeBot) and per page address, plus referral counts from AI assistants. No visitor IP address, user agent or query string is sent.
* When you open the settings screen or press Test connection: the site address and the connection token, to check that the pairing is still valid.

The service is provided by AutoSeoPro.ai.

* Terms of service: https://autoseopro.ai/terms
* Privacy policy: https://autoseopro.ai/privacy

== Installation ==

1. Install and activate the plugin from the Plugins screen.
2. Open the AutoSeoPro.ai menu in the admin sidebar.
3. Sign in to your AutoSeoPro.ai account, add the website, and either click Connect automatically or paste the connection code shown there.

== Frequently Asked Questions ==

= Does the plugin send anything before I connect it? =

No. Until you connect the site, the plugin makes no requests to the service.

= Do I need an account? =

Yes. The plugin is only the WordPress connector; articles and fixes come from your AutoSeoPro.ai account.

= How do I disconnect? =

Use Disconnect on the plugin's settings screen. This forgets the connection token and the signing key, so no further requests are accepted. Deactivating or deleting the plugin stops all requests.

= Does it track my visitors? =

Not unless you ask it to. The counters that look at visitors (AI-crawler visits, 404 paths, page-speed measurements, lead sources) are all off until you switch them on in the settings. When on, they keep daily totals only: no IP addresses, no user agents, no query strings, no cookies, and the 404 counter keeps the referring site name only. Each is described next to its switch. When lead counting is on, the plugin adds a hidden field with the visit's channel and referring site name to this website's own forms only (never to a form that sends to another website or service), and keeps the visit's channel in the visitor's browser for the length of the browser tab (session storage, no cookie).

= Does it report what changes on my site? =

Only if you switch "Share site changes with AutoSeoPro.ai" on. It is off by default. When on, it sends the list described under External services (page addresses and theme, plugin and WordPress changes with their times, never who made them). Activating or deactivating this plugin sends nothing.

= Does it change how WordPress updates plugins? =

No. This edition updates through WordPress.org like any other plugin.

== Changelog ==

= 1.24.3 =
* Changed: the list of changes made on your site (page addresses, theme, plugin and WordPress changes) and the names of active caching and security plugins are sent only if you switch "Share site changes with AutoSeoPro.ai" on. It is off by default, and switching it off deletes the list that was not sent yet.
* Removed: the message to AutoSeoPro.ai when the plugin is activated or deactivated.

= 1.24.0 =
* New: merge duplicate pages. When two published pages are the same article, AutoSeoPro.ai can propose merging them; only when you approve a pair does the page that goes become a draft (nothing is deleted) and its address redirect to the page that stays. Undo publishes it again and removes the redirect.

= 1.23.9 =
* New: every change AutoSeoPro.ai makes to a page (title, description, structured data, image text, a new article) clears that page in your page cache at once, so visitors and search engines see it straight away. The first time a new plugin version runs, the whole page cache is cleared once.
* New: the page-cache clearing also works with Breeze, Hummingbird, Cache Enabler, Comet Cache, WP-Optimize, Nginx Helper, Swift Performance, FlyingPress, NitroPack, Super Page Cache for Cloudflare and the Cloudflare plugin, and with the WP Engine, Kinsta, Pantheon and SpinupWP host caches (each only when it is there).

= 1.23.8 =
* New: when an article exists in more than one language on your site (versions published by AutoSeoPro.ai), each version links to the others with language links in the page head and a small "Read this article in" line above the article. Nothing is added to a post with no other published version, and nothing when WPML, Polylang or TranslatePress manages your languages.

= 1.23.7 =
* Fix: the plugin never overwrites or restores an original image. Image optimisation only writes WebP copies next to your images, and Restore deletes those copies.
* Fix: the lead-source hidden field is only added to this website's own forms, never to a form that sends to another website or service. The setting now says so.
* New: four optional page fixes, each its own setting and off until you turn it on: the missing x-default language link, product structured data for WooCommerce products, browser and CDN cache headers, and basic security headers. Each only adds what is missing and never replaces what your theme or server already sends.

= 1.23.6 =
* Fix: a signed request's one-time code is now claimed in a single atomic step, so two copies of the same request can no longer both pass.
* Fix: the plugin no longer reports theme and plugin file-editor saves.
* Docs: the readme and the Lead counts setting now describe the WooCommerce order totals and the activation and deactivation events that are sent.

= 1.23.5 =
* Fix: the one-time copy of data from the plugin's former tables now carries the Plugin Check code reasons for its queries (table names are the site prefix plus fixed names; nothing a visitor types reaches them).

= 1.23.4 =
* Fix: AutoSeoPro.ai no longer switches plugin features on or off. Every feature is a setting you control on the plugin's settings screen, and all start off.
* Fix: signed requests no longer act as a WordPress user. They run with content capabilities only (posts, pages, media, public taxonomies); users, menus, settings, plugins and themes are out of reach.
* Fix: the visitor counters start off, the loader for a third-party Google script is removed, the plugin shows no admin reminder and no longer redirects on activation, and every text uses the plugin's own text domain.
* New: the plugin removes its own settings, tables and data when it is deleted (uninstall.php).

= 1.23.3 =
* Fix: the connection no longer creates or sends a WordPress password; AutoSeoPro.ai signs each request with a per-site key and the plugin only carries out content requests (posts, pages, media, categories and tags).
* Fix: scripts and the Google tag are added with the WordPress script functions, and every function and setting name starts with the autoseopro_ prefix.

= 1.23.1 =
* Fix: a refresh of a blog post can now be applied through the plugin too (the new SEO title and description, and the added block).

= 1.23.0 =
* New: after you approve a content refresh, AutoSeoPro.ai can add the approved text to a page, product or category as one marked block (and remove it again with Undo). Nothing else on the page is changed.

= 1.22.5 =
* Fix: turning a redirect on, changing it or removing it now clears the page cache for that address, so a cached 404 can no longer keep a new redirect from working.

= 1.22.1 =
* Fix: a link written without https:// (for example example.com) is now found and corrected by the on-site link fix.

= 1.22.0 =
* Hardening for the WordPress.org review: prepared database queries, escaped output, wp_parse_url, wp_delete_file. The directory edition has no update checker and sends nothing before the site is connected.
