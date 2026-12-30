=== PIKAT Inventaris ===
Contributors: reezakim
Tags: inventory, equipment, lending, borrowing, laboratory
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.17.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track who borrowed which item, where it was returned, and whether every accessory came back. The interface is in Indonesian.

== Description ==

**The interface is in Indonesian.** There is no English translation of the screens yet.

PIKAT is for people who lend out shared equipment without charging for it: school and campus labs, student organisations, and school workshops. Staff record who takes a unit, when it is due, and what goes with it, such as an adapter or a cable.

**What makes it different:** a returned unit cannot be borrowed again until its accessories are sorted out and a staff member has inspected it. A unit that comes back without its adapter stays held until the adapter is returned or the case is closed with a reason.

What you can do with it:

* Record places, items, individual units, and the accessories that belong to each unit.
* Hand out and receive units, including returns to a different place than usual.
* Hold units that are incomplete, damaged, lost, or waiting for inspection.
* Let borrowers log in, browse the catalogue, request items, and ask for more time.
* Track consumables by quantity and place, with a history of every change.
* Keep damage reports with photos that only authorised staff can open.
* Import and export CSV files, print item lists per place, and see who did what in the log.
* Send reminder emails before the due date and when a loan is late.

Daily work happens on one page of your site, usually `/pikat/`. The dashboard only holds the settings.

**What it is not:** PIKAT is not a rental or booking shop. There are no prices, deposits, payments, or fines.

= Privacy =

Borrower data (name, ID number, group, WhatsApp number, email, and loan history) stays in the database of your own site. The plugin has no tracking and loads no fonts, scripts, or images from other servers.

The WhatsApp button for staff is a normal link to `wa.me`, a service of WhatsApp. Nothing is sent until someone presses it. At that moment the borrower's number and the prepared message are passed to WhatsApp. See the [WhatsApp terms](https://www.whatsapp.com/legal/terms-of-service) and [privacy policy](https://www.whatsapp.com/legal/privacy-policy).

The plugin suggests a text for your privacy policy under Settings > Privacy. It is not yet connected to the WordPress tools for exporting and erasing personal data.

= Fonts and images =

* Plus Jakarta Sans, Copyright 2020 The Plus Jakarta Sans Project Authors, SIL Open Font License 1.1. The licence is included in `assets/font/OFL.txt`. Source: https://github.com/tokotype/PlusJakartaSans
* The PIKAT logo and the item silhouettes were drawn for this plugin and share its licence.

== Installation ==

1. Upload the zip under Plugins > Add New Plugin > Upload Plugin, then activate it.
2. Open PIKAT in the dashboard menu and press "Buka PIKAT" (Open PIKAT).
3. Add a place under "Tempat", then add your first item and its units under "Barang".
4. To add staff, create a WordPress user with the role "Petugas PIKAT".
5. Open PIKAT in the dashboard again and press "Kirim email percobaan" to check that your site can send email.

== Frequently Asked Questions ==

= What happens to my data when I delete the plugin? =

Nothing. Deactivating or deleting the plugin leaves all data in the database, and everything is back when you install it again. WordPress will still ask whether to delete the plugin "and its data". That question appears for every plugin with its own clean-up step. The data only goes if you chose that in the PIKAT settings.

If you want the data gone, tick "Hapus semua data PIKAT saat plugin ini dihapus" in the PIKAT settings before you delete the plugin. Everything that belongs to PIKAT is then removed, including item photos uploaded through PIKAT, and the PIKAT page moves to the Trash. WordPress user accounts are kept, but they lose their PIKAT permissions. This cannot be undone.

= Emails do not arrive. What can I do? =

The plugin uses the normal WordPress mail function. Many hosts block it, or the messages end up in spam because the server is not authorised to send for your domain. Install an SMTP plugin and connect it to a real mailbox, then send a test email from the PIKAT settings. WordPress can only tell that the message was handed to the server, not that it arrived.

= Why was a reminder late? =

Reminders depend on WP-Cron, which only runs when someone visits your site. On a quiet site they can be late. For exact timing, ask your host to call `wp-cron.php` from a real cron job. The "Terlambat" (late) status is never late itself, because it is calculated every time the page opens.

= Who can see damage photos? =

Only users who can view PIKAT reports: administrators, "Petugas PIKAT", and "Penanggung jawab PIKAT". The photos are stored in the database, not in the uploads folder, so they have no public address. Borrowers cannot open them. Item photos in the catalogue are ordinary Media Library files, and anyone who knows their address can open them.

= How do I back up PIKAT? =

Back up the database and the `wp-content/uploads` folder together. The database holds all records and damage photos. The uploads folder holds the item photos. Make a backup before every plugin update.

= Can I charge for rentals? =

No. PIKAT is made for lending without payment. It has no prices, deposits, or fines.

== Screenshots ==

1. The staff desk: late loans, items that are out, and returns that still need attention.
2. Receiving a unit, with a result for every accessory.
3. The catalogue for borrowers on a phone.
4. Damage reports with their status.
5. The import preview, which shows problems before anything is saved.
6. A printable item list for one place.

== Changelog ==

= 0.17.0 =
* First version that can be installed from a zip file.
* New name: PIKAT Inventaris.
* New option to remove all PIKAT data when the plugin is deleted. It is off by default.
* An older plugin version no longer touches a newer database structure.
