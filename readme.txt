=== Flotille Bridge to Fluent - Integrations for Fluent Plugins ===
Contributors: patricia70
Tags: fluentcrm, points, rewards, fluentcommunity, multisite
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.2.9
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Points for members, community activity in FluentCRM and network tools for the Fluent plugins.

== Description ==

Flotille Bridge to Fluent connects the Fluent plugins on a single site or across a network. Each part is switched on or off in Bridge to Fluent, Settings.

* **Points**: members earn points for what you choose, each with its points and a daily limit: creating an account, FluentCommunity spaces, courses, lessons, posts, comments, likes received, poll votes and follows, FluentAffiliate referrals, FluentCart orders and Fluent Forms entries. Undoing takes the points back. Members spend them on rewards: a single-use FluentCart coupon for their email only, sent by email. One balance per member for the whole network.
* **Points block**: a member's balance, rewards and recent history.
* **Account page**: FluentCart's account page gets Points, Community, Email preferences and Affiliate tabs, so members find everything in one place, and FluentCommunity's menu a "My account" link to it.
* **In FluentCRM**: a Points section on each contact with an Adjust points form, smart codes, Add points and Remove points automation steps, a Points redeemed trigger and a points balance condition.
* **FluentCommunity dates**: real dates instead of "3 days ago", always or after a number of hours.
* **Community activity**: a member's posts and comments on their FluentCRM contact, and network figures of the sites that share their activity.
* **Subsite contacts to the main CRM**: on a network, contacts of every site's FluentCRM are added to the main site's FluentCRM (or another CRM site), tagged with their site and added to the lists you choose, without webhooks. Their status there is the same as on their site, or "overview only" (transactional, never in marketing emails) unless they have a consent tag or list. Unsubscribes, bounces and complaints on the CRM site reach every site; deletions travel both ways (a setting, also used by Erase Personal Data): a deletion on the CRM site deletes the contact with that address on every site. A contact on the CRM site with one subsite's tag and no other site tag is deleted with that subsite's contact. Before switching deletions on, give the CRM site's tag to every such contact you want to keep. Whoever manages FluentCRM on a subsite can add contacts to the CRM site and unsubscribe addresses there (by design): this part is for networks whose site administrators are trusted.
* **Updates** come from the plugin's GitHub releases, as normal updates on the Plugins screen.

Security: please report vulnerabilities privately through GitHub: https://github.com/webpresencecare/flotille-bridge-to-fluent/security/advisories/new . Never in a public support thread.

== Privacy ==

For each change of a member's points the plugin keeps their account, the points, what earned or spent them, the site, the time, a note when an administrator changed them, and the coupon code of a reward. Members see their own history; network administrators see everyone's. WordPress's personal data export lists it; its erase tool, and deleting the account, delete it. With "Subsite contacts to the main CRM" on, contacts are copied into the CRM site's FluentCRM; with "Deletions reach the other sites" on, WordPress's erase tool deletes the person's FluentCRM contact on every site of the network. No cookies. The site's privacy policy guide (Settings, Privacy) has a paragraph about it.

== External services ==

* To check for updates, about twice a day, and to download one when you update, the plugin contacts the GitHub API (api.github.com) and GitHub's download host: sent are the repository's name and the plugin's name as User-Agent. No site or visitor data. GitHub terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service, privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

== Uninstall ==

Deleting the plugin keeps the points history and the settings unless "Delete data on uninstall" is on in its settings. Coupons and copied contacts belong to FluentCart and FluentCRM and stay.

== Changelog ==

= 0.2.9 =
* Ready for PHP 8.6: an internal constant has a new name, because PHP 8.6 reports the old one as deprecated. No change in behavior.

= 0.2.8 =
* Translations: a text that was one entry with two meanings is now two entries for translators, and every hint for translators describes its own text. No change in behavior.

= 0.2.7 =
* French translation (fr_FR): every text of the plugin, in the release zip. No change in behavior.

= 0.2.6 =
* Settings, Contacts: the help text under "Deletions reach the other sites" now gives the rule the plugin has followed since 0.2.2: a contact deleted on another site is deleted on the CRM site only when the contact there has that site's tag and no other site's tag. No change in behavior.
* The release zip now holds a translations template (languages/flotille-bridge-to-fluent.pot) and build/third-party-notices.txt: the npm packages inside the built scripts, each with its version and license.

= 0.2.5 =
* Comments, docs and test data tidied. No change in behavior.

= 0.2.4 =
* Plugins screen: the automatic updates switch stays in sight while a release the site cannot run is on offer. With 0.2.3 the screen said that automatic updates were disabled; no such release is installed either way.
* Code: the browser tests read WordPress's folder from their settings.

= 0.2.3 =
* A release that needs a newer WordPress or PHP than the site has is not installed: WordPress refuses it where it checks, and the plugin's updater refuses the download in every other case. Each release now says which versions it needs.
* Built with the newest WordPress packages.

= 0.2.2 =
* Fix, data loss: with "Deletions reach the other sites" on, a contact deleted on a subsite could delete a contact of the CRM site that was never copied from that subsite (for example one that was on the CRM site before the plugin, with the same address). The CRM site's contact is now deleted only when it carries that subsite's tag and no other site's; a contact without that subsite's tag is left alone.
* Fix, data loss: a contact whose status is changed on the CRM site (in the contact list, on its profile, or by confirming a double opt-in) now gets the CRM site's tag, as a contact added or edited there already did. Before, such a copy was still deleted with the subsite's contact.
* Before switching deletions on: a contact on the CRM site with one subsite's tag and no other site tag is deleted with that subsite's contact. Give the CRM site's tag to every such contact you want to keep. The readme now gives this rule instead of a list of cases.
* Security hardening: on WordPress routes the plugin guards, people without access are refused before WordPress reports what is wrong with their request. The plugin guards no such route today, so nothing changes on sites.
* Readme: the Contacts part is for networks whose site administrators are trusted, because whoever manages FluentCRM on a subsite can add contacts to the CRM site and unsubscribe addresses there (by design).
* Tests: the contact list's Points balance filter is now tested; the plugin is checked on the newest WordPress release as well as on the next version.

= 0.2.1 =
* Code: translations load through WordPress's own loading (the plugin's Domain Path, WordPress 6.8 and later); the plugin no longer calls load_plugin_textdomain(). Nothing changes on sites.

= 0.2.0 =
* Contacts: unsubscribes, bounces, complaints and spam reports on the CRM site reach the contact on every other site (nobody is ever subscribed from there).
* Contacts: deletions can travel both ways (setting "Deletions reach the other sites", off until switched on): a contact deleted on a site leaves the CRM site once no other site has it; one deleted on the CRM site is deleted everywhere. With it, WordPress's Erase Personal Data deletes the person's contact on every site.
* Contacts: "Status on the CRM site": same as on their site, or overview only (transactional) unless they have a consent tag or list; "Lists on the CRM site" every copy joins.
* Contacts added or changed on the CRM site itself get its site tag, so a subsite's deletion never removes them. Contacts from before 0.2.0 that signed up on the CRM site after being copied have no such tag yet: check them before switching deletions on.
* A consent tag or list added to an existing contact is copied too (FluentCRM fires no "updated" for it).

= 0.1.0 =
* First version: points (earning, rewards, Points block, FluentCRM section, smart codes, automation steps, trigger and condition), account page tabs and the My account link, FluentCommunity dates, community activity, subsite contacts to the main CRM.
