# Flotille Bridge to Fluent - Integrations for Fluent Plugins

Points for members, community activity in FluentCRM and network tools for the Fluent plugins.

Works with FluentCRM, FluentCommunity, FluentAffiliate, FluentCart and Fluent Forms, all optional: each part uses only the plugins that are active. Network-only on a multisite (one points balance per member for the whole network, settings in Network Admin); on a single site, the site's administrators manage it.

## What it does

Five parts, each switched on or off in **Bridge to Fluent, Settings**:

- **Points** (on by default; every event starts off):
  - **Earning**: each event has a switch, its points and a daily limit (most awards in 24 hours, 0 for none). Creating an account (welcome bonus, once); FluentCommunity: joining a space, enrolling in a course, completing a lesson or a course, writing a post or a comment, getting a like on a post (for the author, never one's own like), voting in a poll, following a member (FluentCommunity Pro); FluentAffiliate: a referral whose commission is due (for the affiliate; "Count referrals with zero commission" keeps 0% referrals); FluentCart: points for each whole currency unit paid; Fluent Forms: an entry sent by a logged-in member, from chosen forms or all. Undoing takes the points back: leaving, deleting, unliking, unfollowing, marking a lesson incomplete, a rejected or deleted referral, a refund (partial refunds take back their share). The same thing never gives points twice.
  - **Spending**: rewards (name, cost in points, a percentage or a fixed amount off, days of validity). Redeeming makes a single-use FluentCart coupon for the member's email only, on the shop site (the main site unless chosen). If FluentCart cannot make it, the points are given back. The plugin emails the code (subject and text editable, through FluentCRM when it is active), and starts FluentCRM's "Points redeemed" automations.
  - **Points block** (`flotille-bridge-to-fluent/points`): the logged-in member's balance, the rewards with Redeem buttons (asks to confirm; on the shop site, elsewhere a link to it) and their recent history; a login link for visitors.
  - **In FluentCRM**, on every site where it runs: a Points section on each contact (balance and history; for the plugin's managers an Adjust points form with a required reason), smart codes `{{bridge_points.balance}}` and `{{bridge_points.last_coupon}}`, automation steps Add points and Remove points (never below zero), the trigger Points redeemed, and a Points balance condition for automations and contact filters. Contacts are linked to members by their account, or by their email.
  - **Bridge to Fluent, Points**: totals, the whole history (filters by event, search in notes and codes, one member), and Adjust points for any member.
- **Account page** (on by default): FluentCart's own account page (orders, subscriptions, downloads, addresses) gets tabs, so members find everything in one place: **Points** (the Points block), **Community** (their spaces and courses on this site and the sharing sites, with links to the community and their community profile), **Email preferences** (FluentCRM's own form: name, mailing lists, unsubscribe) and **Affiliate** (FluentAffiliate's own portal, or its form to join). Each tab can be switched off and shows only where its plugin runs. Added through FluentCart's API for account tabs (`fluent_cart_api()->addCustomerDashboardEndpoint()`), at `<account page>/points/`, `/community/`, `/email-preferences/`, `/affiliate/`. FluentCommunity's main menu gets one **My account** link to that page (or **My points** to the points page chosen in the settings when there is no account page); FluentCommunity's menu settings can move or hide it.
- **FluentCommunity dates**: real dates instead of "3 days ago" in FluentCommunity's portal, always, or once older than a number of hours; FluentCommunity's date format or a dayjs format.
- **Community activity**: a Community activity section on FluentCRM contacts (the member's latest posts and comments, on this site and on the sites that share their activity), and the **Community** screen: members, posts and comments of the last 30 days, spaces and courses with their members, for each sharing site; a member's spaces and courses everywhere. A site shares nothing until it is chosen in the settings.
- **Subsite contacts to the main CRM** (networks): contacts added or changed in a subsite's FluentCRM are added or updated in the CRM site's FluentCRM (the main site unless chosen), tagged "Site: <name>" (slug `site-<id>`) and added to the **Lists on the CRM site** (slugs; a missing list is made). No webhook and no secret: the plugin writes to the other sites directly, and ignores the contact actions its own writes cause, so nothing travels back and forth. Existing contacts: "Copy existing contacts" in the settings, or `wp flotille-bridge-to-fluent contacts copy --site=<id> [--run]` (a dry run without `--run`).
  - **Status on the CRM site**: "Same as on their site", or "Overview only, unless they consent": copies are `transactional` (never in marketing emails) unless the contact has one of the **Consent tags or lists** (slugs, for example `global-news`) on their site; a consent tag or list added later is copied too. Removing it later does not unsubscribe them on the CRM site (FluentCRM never downgrades a subscribed contact): they unsubscribe there. Always: unsubscribes, bounces, complaints and spam reports are copied; a subscribed contact of the CRM site is never downgraded and a suppressed one never subscribed again.
  - **From the CRM site**: when a contact there becomes unsubscribed, bounced, complained or spammed, the contact with that email on every other site with FluentCRM gets the same status. Nobody is ever subscribed on a site from the CRM site. A subsite's unsubscribe reaches the CRM site only, not the other subsites.
  - **Deletions reach the other sites** (off until switched on), exactly:
    - A contact deleted on a subsite: the CRM site's contact with that address is deleted only when it carries that subsite's tag (`site-<id>`) and no other site's tag. With another site's tag on it, only that subsite's tag is removed. Without that subsite's tag, nothing changes on the CRM site: the contact there was never copied from that subsite (a contact of the CRM site from before the plugin, or another subsite's).
    - A contact deleted on the CRM site: the contact with that address is deleted on every other site with FluentCRM, whether or not it was ever copied.
    - A contact added or changed on the CRM site itself (its fields, tags, lists or status) gets the CRM site's tag `site-<CRM site ID>`, and so does a contact without any site tag when a copy arrives. That tag keeps the contact. FluentCRM does not report everything that happens to a contact, so do not rely on the tag being there: **a contact on the CRM site with one subsite's tag and no other site tag is deleted with that subsite's contact. Before switching deletions on, give the CRM site's tag to every such contact you want to keep.**
    - WordPress's Erase Personal Data (Tools) then gets an eraser, "FluentCRM contacts of the network", that deletes the person's contact through FluentCRM on the CRM site and on every other site with FluentCRM, wherever it runs.
  - **For networks whose site administrators are trusted**: by design, whoever manages FluentCRM on a subsite writes to the CRM site through this part. Adding a contact on their site adds that address to the CRM site's FluentCRM (subscribed there when "Status on the CRM site" is "Same as on their site", with their site's tag and the chosen lists) and updates the name, phone, country and city of a contact already there; setting their own contact to unsubscribed, bounced, complained or spammed gives the same status to the contact with that address on the CRM site; with deletions on, deleting their contact removes the copy made from their site. The plugin does not check who the subsite's user is beyond FluentCRM's own permissions on that subsite. On a network where site administrators are not all trusted with the main list, leave this part off.
- **Privacy**: policy text, exporter (the member's points history) and eraser (deletes it). Deleting an account deletes its history.
- **Uninstall**: keeps everything unless "Delete data on uninstall" is on: then the points table, the settings and the cached figures go. Coupons and copied contacts belong to FluentCart and FluentCRM and stay.
- **Updates** from the plugin's GitHub releases, until it is on wordpress.org (`includes/class-updater.php`, its own updater: only its own public repository, the zip's size and sha256 checked against the release, git working copies never updated). A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case. Shares nothing with any other plugin.

## Data model

| Kind | Name | Notes |
|---|---|---|
| Table (network) | `{base prefix}flotille_bridge_to_fluent_points` | One row per change of a member's points: `user_id`, `points` (negative: removed), `event`, `ref` (what earned them, for example `post/<site>/<id>`; awarded once while it counts), `reverses` (the row it takes back or refunds), `site_id`, `actor_id` (who changed it by hand), `note`, `detail` (coupon code of a reward; order total of a referral), `created_at` (UTC). A balance is the sum of the member's rows. |
| Network option (option on a single site) | `flotille_bridge_to_fluent_settings` | `parts`, `points` (`events`, `rewards`, `shop_site`, `page`, `zero_commission`, `forms`, `email`, `email_subject`, `email_body`), `dates` (`mode`, `hours`, `format`), `community` (`sites`, `limit`), `contacts` (`crm_site`, `status`, `consent`, `lists`, `deletions`), `account` (`tabs`), `delete_data`. |
| Network option | `flotille_bridge_to_fluent_db_version` | Version of the table's structure. |
| Site transient | `flotille_bridge_to_fluent_community` | Community figures, ten minutes. |
| Block | `flotille-bridge-to-fluent/points` | Attributes `showRewards`, `showHistory` (bool), `historyCount` (1 to 50); script module `view.js` (store `flotille-bridge-to-fluent/points`). |
| FluentCRM | Section keys `flotille_bridge_points`, `flotille_bridge_community`; smart code group `bridge_points`; steps `flotille_bridge_add_points`, `flotille_bridge_remove_points`; trigger `flotille_bridge_to_fluent_points_redeemed`; condition group `bridge_points` | Tags `site-<id>` ("Site: <name>") in the CRM site's FluentCRM. |
| FluentCart | Coupons `PTS-<10 characters>` | Single use, `email_restrictions` the member's email, not shown at checkout. |
| FluentCart | Account tabs `points`, `community`, `email-preferences`, `affiliate` | Read: `fluent_cart_store_settings` (`customer_profile_page_id`) of the shop site, for the account page's address. |
| FluentCommunity | Main menu item `flotille_bridge_account` | Through `fluent_community/default_main_menu_items`. |
| REST | `flotille-bridge-to-fluent/v1/points/redeem` | POST, any logged-in member, for their own points. |
| REST | `points/entries`, `points/adjust`, `points/summary`, `members`, `settings`, `contacts/copy`, `community/summary`, `community/member` | The plugin's managers only (network administrators; administrators on a single site). All declared through `Routes`. |
| Actions | `flotille_bridge_to_fluent_points_changed` (user, points, row), `flotille_bridge_to_fluent_points_redeemed` (user, code, reward, row) | Filters: `flotille_bridge_to_fluent_coupon` (coupon fields), `flotille_bridge_to_fluent_referral_user`. |
| Script handles | `flotille-bridge-to-fluent-points`, `-community`, `-settings` (admin screens); `flotille-bridge-to-fluent-dates` (FluentCommunity's portal) | From `build/`. |

## Privacy

For each change of a member's points the plugin keeps their account ID, the points, what earned or spent them, the site, the time, a note when an administrator changed them, and the coupon code of a reward. Members see their own history (notes included); the plugin's managers see everyone's, and FluentCRM users see it on contacts. WordPress's personal data export lists it; its erase tool, and deleting the account, delete it. With "Subsite contacts to the main CRM" on, contacts (email, name, phone, country, city, subscription status) are copied into the CRM site's FluentCRM; with "Deletions reach the other sites" on, the erase tool deletes the person's FluentCRM contact on every site of the network. No cookies; nothing is sent to other websites except update checks (below).

## Outside services

- **GitHub** (`api.github.com` and its download host): the server checks the plugin's releases for updates, about twice a day, and downloads a release when you update. No site or visitor data is sent.

## Security conventions

Every way into the plugin goes through one class, and one test calls each of them as someone who should not get in.

- **`includes/class-routes.php`**: every REST route is declared with `Routes::rest()` and a named policy: `manage_site`, `manage_network`, `edit_item` (with the post type), `logged_in` (any logged-in user, acting only on their own data, with a reason) or `public` (with a reason in words). An optional `refine` check can only refuse more. A route without a known policy, a public one without a reason, or one with its own `permission_callback` is not registered, and WordPress reports it (shown with `WP_DEBUG`); a route of the namespace registered with `register_rest_route()` directly is removed. Core's routes of the plugin's private post types and taxonomies are kept to a capability with `Routes::guard_type()` and `Routes::guard_taxonomy()`, in any letter case. Admin-ajax: avoid it; if needed, `Routes::ajax()` registers an action for logged-in users with its capability and nonce, never for visitors.
- **`tests/phpunit/RouteSecurityTest.php`** (`@group security`): lists every route of the namespace, every guarded core route (lower, upper and mixed case, lists and single items) and every admin-ajax action of the plugin's code, calls each as a visitor, a subscriber and an administrator of another site, and expects 401 or 403 (a `logged_in` route: from visitors); a public route must answer without anything of a draft, private or password-protected post. New routes are covered without changing the test.
- **`SECURITY.md`**: how to report a vulnerability, and the release checklist.

## Development

The block and the admin screens are built with `@wordpress/scripts` (`src/` into `build/`, committed: the release zip ships it as built and tested). The blocks build also writes `build/blocks/blocks-manifest.php` (`--blocks-manifest`), which registers every block in one call (`wp_register_block_types_from_metadata_collection()`): a new block is a new folder in `src/blocks/`, nothing to add in PHP. Block icons come from `@wordpress/icons`, menu icons are core icon names (`core/<name>`, `wp-includes/assets/icon-library-manifest.php`). **Front-end behavior uses the Interactivity API**, never plain DOM scripts or jQuery: a block declares `"supports": { "interactivity": true }` and `"viewScriptModule": "file:./view.js"`, its PHP render writes the `data-wp-*` directives and the translated texts, and `view.js` holds a store (`@wordpress/interactivity`); `--experimental-modules` (last on the build line) builds it. The Points block shows each part. DataViews (`@wordpress/dataviews/wp`) is bundled: WordPress does not provide it. One exception: the FluentCommunity dates script (`src/dates/`) is a classic script printed in FluentCommunity's portal, which is its own application, not made of blocks.

FluentCRM, FluentCart and the other Fluent plugins are not loaded in the PHPUnit tests: their actions are fired with objects shaped like theirs, and stand-ins for FluentCart's coupon model and for FluentCRM's contacts (with its status rules and hooks, through `Contacts::use_store()`) are in `tests/phpunit/fixtures/`. PHPStan reads the FluentCRM and FluentCart classes the plugin uses from `stubs/fluent.php`. With the Fluent plugins, check on a network: an event earning points, a reward redeemed (coupon and email), the Points section and its Adjust form, the automation steps and trigger, a subsite contact reaching the CRM site (with overview only and a consent tag), an unsubscribe and a deletion on the CRM site reaching a subsite, the dates in FluentCommunity. After every build, `bin/guard-build.mjs` adds the direct access guard to the generated PHP files (`*.asset.php`, `blocks-manifest.php`); `bin/build-zip.sh` refuses a build without it.

```
npm install
npm run format
npm run build
npm run lint:js
npm run lint:style
```

After every build, `bin/third-party-notices.js` writes `build/third-party-notices.txt`: the npm packages whose code webpack put into the built files (`webpack.config.js` adds that list to wp-scripts' own configuration), each with its version, license and license text.

PHP checks (`composer install` brings the tools):

```
vendor/bin/phpcs --standard=phpcs.xml.dist
vendor/bin/phpstan analyse -c phpstan.neon.dist
bash bin/install-wp-tests.sh /tmp/wp-tests      # the newest WordPress release and its test library (WP_BUILD=nightly: the nightly); DB_NAME, DB_USER, DB_PASSWORD, DB_HOST
export WP_TESTS_DIR=/tmp/wp-tests/develop/tests/phpunit WP_TESTS_CONFIG_FILE_PATH=/tmp/wp-tests/wp-tests-config.php
vendor/bin/phpunit                              # multisite
vendor/bin/phpunit -c phpunit-single.xml.dist   # single site
```

PHPUnit runs on its own test database, never on a site's data.

**Browser tests.** The Playwright tests in `tests/e2e/` are not run on GitHub, and nothing in this repository installs or configures Playwright. To run them you need `@playwright/test` and `@axe-core/playwright` installed yourself; a Playwright configuration of your own (`testDir` this folder, `baseURL` the main site's address, and the stored login of a network administrator); and WP-CLI (`wp`) on the same machine, working on that network. The tests read one environment variable, `E2E_WP_PATH` (the WordPress folder; without it WP-CLI finds WordPress from the folder the tests run in). They expect a WordPress multisite used for tests, never a live one, in English, with Flotille Bridge to Fluent active for the whole network and its setting "Deletions reach the other sites" off, as on a new network; the Fluent plugins are not needed. They create and delete their own account (its points history goes with it) and page, and put back the plugin's settings.

**Translations.** `languages/flotille-bridge-to-fluent.pot` is the template translators start from, made with WP-CLI from the PHP files and the built scripts. Refresh it after `npm run build` when texts have changed, from the plugin's folder:

```
wp i18n make-pot . languages/flotille-bridge-to-fluent.pot --exclude=node_modules,vendor,tests,src,bin,stubs,dist --headers='{"Report-Msgid-Bugs-To":"https://github.com/webpresencecare/flotille-bridge-to-fluent/issues"}'
```

**On GitHub** (`.github/workflows/ci.yml`, every push to `main` and every pull request): php -l on PHP 8.4, 8.5 and 8.6, PHPCS, PHPStan (PHP 8.4), JavaScript and style lint with a fresh build equal to the committed `build/`, PHPUnit multisite and single site on PHP 8.4, 8.5 and 8.6, each against the newest WordPress release and the nightly (`bin/install-wp-tests.sh`). Playwright stays local (it needs a running network). Wait for the green tick on the commit before tagging a release: a tag `vX.Y.Z` builds `<slug>.zip` (`bin/build-zip.sh`) and publishes the release.

## Security

Please report vulnerabilities privately, never in a public issue: see [SECURITY.md](SECURITY.md).

## Contributing

Reviews, tests and issues are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

GPL-2.0-or-later. The built scripts contain code of npm packages under their own licenses (most of them MIT): `build/third-party-notices.txt`, also in the release zip, names each one with its version and its license text.
