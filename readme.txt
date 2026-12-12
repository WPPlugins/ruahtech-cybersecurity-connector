=== RuahTech Cybersecurity Connector ===
Contributors: baburuah
Tags: security, vulnerability, plugins, monitoring
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lets Ruah Tech's SecureFlow service tell you when a plugin, theme or WordPress version on this site has a published vulnerability. Read-only.

== Description ==

SecureFlow, Ruah Tech's website security service, checks your website every week. With this plugin it can also see which plugins, themes and versions the site runs, and tell you when one of them has a published vulnerability and what version fixes it.

What SecureFlow can read, and nothing more:

* WordPress's version, and whether WordPress knows of an update.
* The PHP version, as PHP reports it.
* Each plugin and theme: its slug, name and version, whether it is active, and whether WordPress knows of an update.
* Each drop-in (such as `object-cache.php`): its file name, name and version.
* When WordPress last checked for updates, so SecureFlow knows how current that update information is.

It reads no posts, pages, users, settings or files, and it never changes anything on your site. It adds a "SecureFlow reader" role that can sign in and read that list, so SecureFlow never needs an administrator account.

The plugin makes no outgoing requests of its own and adds no tracking. It answers one read-only REST route, and only to a user with the SecureFlow reader role.

== External services ==

This plugin exists so that SecureFlow, a website security service run by Ruah Tech Solutions, can read this site's software inventory. SecureFlow is an external service: the plugin does nothing useful without a SecureFlow account.

* **What is shared:** the WordPress version and whether an update is known, the PHP version, each plugin and theme's slug, name, version, whether it is active and whether WordPress knows of an update, each drop-in's file name, name and version, and when WordPress last checked for updates. Nothing else: no posts, pages, users, settings, file contents or visitor data.
* **When:** only after a site administrator connects the site in SecureFlow, by creating a user with the SecureFlow reader role and an Application Password for it. SecureFlow then reads the list from `/wp-json/secureflow/v1/inventory` about once a day, and when someone asks SecureFlow to check the site again. The plugin itself never sends anything: SecureFlow asks, signed in as that user, and the site answers.
* **Why:** to match the site's software against published vulnerabilities and tell the site owner which versions fix them.
* **Stopping it:** revoke the Application Password, delete the SecureFlow reader user, or remove the plugin.

The service is provided by Ruah Tech Solutions: [Terms of Service](https://www.ruah.ai/terms), [Privacy Policy](https://secureflow.ruah.ai/legal/privacy).

== Installation ==

1. In wp-admin, go to Plugins → Add New Plugin, search for "RuahTech Cybersecurity Connector", select Install Now, then Activate.
2. Go to Users → Add New User and create a user with the role "SecureFlow reader". Leave First Name and Last Name empty.
3. In SecureFlow, connect WordPress with your site's address and that username, then approve the connection in WordPress while signed in as that user. If you are signed in as an administrator, the approval page says so and offers to sign you in as the SecureFlow reader instead. Or edit that user, create an Application Password named "SecureFlow" under Application Passwords, and give SecureFlow the username and that password.

Tools → SecureFlow shows these steps again, and whether the site is ready: whether the SecureFlow reader role exists, whether a user SecureFlow accepts has it, whether that user has an Application Password, and when one was last used. It never shows a password.

== Frequently Asked Questions ==

= Why not use my administrator account? =

SecureFlow needs to read, not to change anything, so it refuses administrator accounts. Without this plugin, WordPress only lists plugins to users who can also switch them on and off; with it, the SecureFlow user can read the list and do nothing else.

= Does the plugin contact SecureFlow? =

No. It makes no outgoing requests. SecureFlow reads the inventory from your site, signed in as the SecureFlow reader user you create, and only after you connect the site.

= Opening the inventory address says I am not allowed. Is something broken? =

No. `/wp-json/secureflow/v1/inventory` answers only the SecureFlow reader, signed in with an Application Password, which is how SecureFlow reads it. An administrator gets "Sorry, you are not allowed to do that." (403): the role exists so that SecureFlow never needs an administrator. A browser gets the same answer as a 401, even when you are signed in, because WordPress's REST API ignores a browser's sign-in unless the page sends a security token with it. To check the connection, see Tools → SecureFlow, or select "Check access again" on the WordPress connection in SecureFlow.

= What happens when I remove the plugin? =

On every site it ran on, the "SecureFlow reader" role is removed, and the Application Passwords SecureFlow signed in with are revoked. A user whose only role was SecureFlow reader loses all its Application Passwords; any other user loses only SecureFlow's. The users themselves are kept, with no access: delete the SecureFlow reader user under Users if you no longer need it.

= I installed SecureFlow Connector before. What do I do? =

This is the same plugin under a new name. Activate RuahTech Cybersecurity Connector, then deactivate and delete SecureFlow Connector. The SecureFlow reader role and its users stay as they are. Deleting SecureFlow Connector 1.0.1 or later also revokes the Application Password SecureFlow signed in with, so then connect the site to SecureFlow again. While both are active, RuahTech Cybersecurity Connector leaves the work to SecureFlow Connector and reminds you to remove it.

= Does it work on a multisite network? =

Yes. Activated for the whole network, it adds the SecureFlow reader role on every site, and on each site added later. Each site is connected to SecureFlow on its own.

== Screenshots ==

1. Tools → SecureFlow: whether this site is ready, and the steps to connect it to SecureFlow.
2. Adding the SecureFlow reader user, with its own role.
3. The site's plugins and themes in SecureFlow, with the versions that fix a published vulnerability.

== Changelog ==

= 1.0.6 =
* WordPress's approval page reads only the four query arguments it needs, and sanitizes and validates each: plain text for the name, a UUID for the app id, http(s) addresses for the return links.
* The style that hides "Yes, I approve" from a user SecureFlow will refuse is now added with wp_add_inline_style() on the admin enqueue, not printed.

= 1.0.5 =
* The plugin's author link now points to Ruah Tech Solutions' website, ruahtech.com.au. Nothing else changed.

= 1.0.4 =
* Renamed from SecureFlow Connector to RuahTech Cybersecurity Connector, for the WordPress.org directory. It does the same and keeps the SecureFlow reader role and its users. If SecureFlow Connector is installed, activate this plugin, then deactivate and delete SecureFlow Connector, and connect the site to SecureFlow again.

= 1.0.3 =
* Tools → SecureFlow starts with four checks: the SecureFlow reader role exists, a user SecureFlow accepts has it, that user has an Application Password, and when one was last used. The steps name "Approve in WordPress" as the recommended way to connect.
* A SecureFlow reader role left without its capability, for example by a role editor, is repaired on the next admin page, as a missing role already was.

= 1.0.2 =
* WordPress's approval page for SecureFlow now warns an administrator, by username, that SecureFlow will refuse the connection, hides "Yes, I approve", and offers "Log out and sign in as secureflow-reader", which returns to the same approval.

= 1.0.1 =
* Multisite: activated for the whole network, the SecureFlow reader role is added on every site, and on sites added later. A network activated with 1.0.0 gets it on each site's next admin visit.
* Removing the plugin also revokes the Application Passwords SecureFlow signed in with. Users are kept.
* The inventory also lists drop-ins, and says when WordPress last checked for updates.
* Tools → SecureFlow shows whether the site is ready: the users with the SecureFlow reader role and their Application Passwords, and the steps for approving SecureFlow in WordPress.
* The readme now says SecureFlow reads the site about once a day, and the FAQ explains why the inventory address refuses an administrator (403) or a browser (401): both are by design.

= 1.0.0 =
* First release: the read-only inventory endpoint and the SecureFlow reader role.

== Upgrade Notice ==

= 1.0.6 =
Stricter handling of the approval page's query arguments.

= 1.0.5 =
Updates the author link only.

= 1.0.4 =
Renamed from SecureFlow Connector. Install this plugin, delete SecureFlow Connector, then connect the site to SecureFlow again. The SecureFlow reader role and its users stay as they are.

= 1.0.3 =
Tools → SecureFlow shows at a glance whether the site is ready to connect.

= 1.0.2 =
Warns an administrator on WordPress's approval page before they approve a connection SecureFlow would refuse.

= 1.0.1 =
Multisite support, and removing the plugin now revokes SecureFlow's Application Passwords.

= 1.0.0 =
First release.
