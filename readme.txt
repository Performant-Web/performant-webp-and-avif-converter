=== Performant WebP and AVIF Converter ===
Contributors: performantweb
Tags: webp, avif, image converter, images, performance
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Makes WebP and AVIF copies of your images on your own server. No account, no credits. Your originals are never changed or deleted.

== Description ==

Performant WebP and AVIF Converter makes WebP and AVIF copies of your images on your own server, using WordPress's own image editor. There is no account to create and no credits to buy, and nothing is sent to a service.

Your originals are never changed or deleted. A copy is kept only if it is smaller than the file it came from; otherwise the original is served and the skip is listed with its reason.

To convert your existing library, press "Convert all" on the WebP and AVIF screen under Media. It works one image per step, so a large library does not overload the server. The run is resumable: if it stops, it carries on where it left off, and you can cancel it at any time.

Pages are served through `<picture>` markup: the browser gets AVIF or WebP when it supports them, and the original image is the fallback. The plugin writes no server rules, so a page cache or CDN serves the same markup to every visitor and the browser chooses the format.

If you are looking for an imagify alternative that keeps your images on your own server, this is it.

Not every image is covered. The "Not covered" section of the screen says which ones stay as the originals.

== WP-CLI ==

* `wp webp-avif convert [--dry-run] [--network]` converts the Media Library, and carries on where an interrupted run stopped. `--dry-run` lists what it would do and changes nothing. On a multisite network, `--network` runs each site in turn and ends with one line per site.
* `wp webp-avif status [--format=table|json] [--network]` shows what this server can make, the counts and the jobs.
* `wp webp-avif remove <id>... | --all [--network] [--yes]` removes the converted copies of some images or of all of them. Originals are never touched. With `--network`, on a multisite network, `--all` runs on every site in turn, after one confirmation, and ends with one line per site.

== Installation ==

1. Install and activate the plugin.
2. Open Media → WebP and AVIF. Read the sentence "This server can make…" at the top of the screen: it says which formats this server can make.
3. Press "Convert all" to convert your existing images.

New uploads are converted automatically from the moment the plugin is active. Nothing in your existing library is converted until you press "Convert all".

== External services ==

This plugin makes no outside requests.

== Frequently Asked Questions ==

= This server can make WebP. It cannot make AVIF. =

The same sentence appears on the WebP and AVIF screen. The formats depend on the image library on this server. Images still get WebP copies. Ask your host whether that library can write AVIF.

= This server cannot make WebP or AVIF. =

The same sentence appears on the WebP and AVIF screen. Nothing is converted on this server and the original images are served as they are. Ask your host whether the image library can write WebP or AVIF.

= Why was an image skipped? =

Each skipped image is listed with its reason and, where there is one, a fix:

* Animated image. A copy would keep only the first frame. None needed. The original is served.
* The copy was not smaller than the original, so it was not kept. None needed. The original is already small.
* Too large for this server's memory. Ask your host to raise PHP's memory_limit, or upload a smaller image.
* CMYK colour profile. A copy could show the wrong colours. Save the image as RGB and replace it.
* This image can't be converted on this server.
* The image file is missing from the uploads folder. Upload the image again.
* The copy could not be saved in the uploads folder. Check that the uploads folder is writable and the disk has space.
* Conversion failed. Copy the diagnostics from this screen and paste them in the support forum.

= Does it change my original images? =

No. Originals are never changed or deleted. WebP and AVIF copies are written next to them in the uploads folder.

= Do the WebP and AVIF copies keep EXIF data? =

It depends on the image editor your server uses; the plugin changes nothing. With Imagick, the copies keep the EXIF data (camera, date, GPS if the photo had it) and the colour profile. With GD, the copies keep neither. Your originals are never changed, so they keep everything. If you do not want location data on your site, remove it from the original before you upload it. The Media screen's diagnostics show which editor you have.

= What happens on uninstall? =

Uninstall removes the WebP and AVIF copies the plugin made, then its data, unless "Keep data on uninstall" is ticked. With that option ticked, the copies stay on disk but are not served. Originals are never touched.

= Does it work with my page cache or CDN? =

Yes. The plugin writes no server rules and does not read the browser's Accept header, so the markup is the same for every visitor, and a page cache or CDN that keys on the URL serves it unchanged.

= Which images does it not cover? =

These images stay as the originals: CSS background images; `<img>` tags that a theme or page builder prints without WordPress's image functions, and images in a Custom HTML widget; images hotlinked from other sites; images in custom fields.

= Getting help =

Copy the diagnostics from the WebP and AVIF screen and paste them in the support forum.

== Changelog ==

= 0.1.0 =
* In development.
* `wp webp-avif remove --all --network` removes the converted copies on every site of a multisite network, one site at a time, with one line per site. Originals are never touched.
* The WebP and AVIF quality settings now take effect. WordPress was resetting the quality to its own default when it changed the file type. Defaults stay at WebP 80 and AVIF 60, measured on a fixed set of images.
* One screen under Media, "WebP and AVIF": status, what this server can make, Convert all with progress, Skipped, Remove converted files, settings and what is not covered. "What is not covered" names images in a Custom HTML widget, on the screen and in the FAQ.
* An image that has converted copies shows "WebP and AVIF" on its own edit screen and in the attachment details, with "Remove converted files" linking to the same removal as the Media Library.
* "Copy diagnostics" on the screen and a section in Site Health → Info: plain facts to paste when you ask for help. Nothing is sent anywhere.
* A background job that fails 3 times in a row stops and says why in the event log; uninstall also removes the job locks.
* Uninstall removes the WebP and AVIF copies it made, then its data, unless "keep data" is ticked. Originals are never touched, and `.webp` or `.avif` files next to images it never handled stay.
* The memory guard measures against the larger of the server's memory limit and the image memory limit WordPress grants. When one of them is unlimited, it uses the other, so an image too big for it is skipped as "too large", not decoded.
