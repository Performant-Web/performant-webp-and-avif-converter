=== Performant WebP and AVIF Converter ===
Tags: webp, avif, image converter, images, performance
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Makes WebP and AVIF copies of your images on your own server. No account, no credits. Your originals are never changed or deleted.

== Description ==

Performant WebP and AVIF Converter is in development and not yet released.

== WP-CLI ==

* `wp webp-avif convert [--dry-run]` converts the Media Library, and carries on where an interrupted run stopped. `--dry-run` lists what it would do and changes nothing.
* `wp webp-avif status [--format=table|json]` shows what this server can make, the counts and the jobs.
* `wp webp-avif remove <id>... | --all [--yes]` removes the converted copies of some images or of all of them. Originals are never touched.

== Frequently Asked Questions ==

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

= Which images does it not cover? =

These images stay as the originals: CSS background images; `<img>` tags that a theme or page builder prints without WordPress's image functions; images hotlinked from other sites; images in custom fields.

== Changelog ==

= 0.1.0 =
* In development.
* One screen under Media, "WebP and AVIF": status, what this server can make, Convert all with progress, Skipped, Remove converted files, settings and what is not covered.
* "Copy diagnostics" on the screen and a section in Site Health → Info: plain facts to paste when you ask for help. Nothing is sent anywhere.
* A background job that fails 3 times in a row stops and says why in the event log; uninstall also removes the job locks.
* Uninstall removes the WebP and AVIF copies it made, then its data, unless "keep data" is ticked. Originals are never touched, and `.webp` or `.avif` files next to images it never handled stay.
* The memory guard measures against the larger of the server's memory limit and the image memory limit WordPress grants. When one of them is unlimited, it uses the other, so an image too big for it is skipped as "too large", not decoded.
