# SPEC: Performant WebP and AVIF Converter

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-webp-and-avif-converter` (free on WordPress.org: yes, the plugin API returned "Plugin not found", checked 2026-12-25). The spec file keeps the name `performant-image-conversion` from the research. |
| Status | approved 2026-12-25 |
| Category | site-health-performance |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-image-conversion.md` (figures of 2026-12-25) |
| Prefix | `perfconv_` (options, hooks, meta); namespace `Performant\ImageConversion`; REST `performant-image-conversion/v1`; CLI `wp webp-avif` |

## 1. One-liner

Makes WebP and AVIF copies of your images on your own server. No account, no credits. Your originals are never changed or deleted.

(131 characters.)

## 2. The problem and who has it

Images are the largest part of most pages. Owners want WebP and AVIF copies, but the best-known tools hold AVIF or the whole job behind paid credits, or break images, or run a bulk job so slowly it fails on a shared host.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or store owner | Make pages lighter without a paid plan or an account | Pages get lighter; images still look right; nothing is lost or broken |
| Developer or agency | Do it on a client's host without surprises | Safe on weak hosts; says plainly what it can't cover; leaves no trace on uninstall |

## 3. Evidence: the pains we fix

Read from the first page of 1 and 2 star reviews on 2026-12-25 (not a full count). The research file has the quotes and counts.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Conversion or AVIF held behind payment: "Unlimited plans DO NOT ALLOW AVIF", "This is 100% paid", "not even a trial of avif? really?" | reviews of [ShortPixel](https://wordpress.org/support/plugin/shortpixel-image-optimiser/reviews/?filter=1), [Imagify](https://wordpress.org/support/plugin/imagify/reviews/?filter=1), [Converter for Media](https://wordpress.org/support/plugin/webp-converter-for-media/reviews/?filter=1) | WebP and AVIF made on the server, no credits (F1, F2) |
| P2 | Not converting: "Does not convert images to webp", "did not convert all images" | reviews of [Converter for Media](https://wordpress.org/support/plugin/webp-converter-for-media/reviews/?filter=1), [ShortPixel](https://wordpress.org/support/plugin/shortpixel-image-optimiser/reviews/?filter=1) | A run summary that counts converted and skipped, each skip with its reason (F3, F4) |
| P3 | Broke or lost images: "Images deleted", "Deleted images. Crashed DB", "Creates a lot of duplicate images", "Broke most of the images" | reviews of [Imagify](https://wordpress.org/support/plugin/imagify/reviews/?filter=1), [ShortPixel](https://wordpress.org/support/plugin/shortpixel-image-optimiser/reviews/?filter=1) | Originals are never touched (§6); copies only; one-click removal (F6) |
| P4 | Bulk too slow or killing the site: "The worst and slowest bulk optimization tool", "Killed my site" | reviews of [Imagify](https://wordpress.org/support/plugin/imagify/reviews/?filter=1) | One image per step, memory guard, resumable (F3) |
| P5 | Nags and bloat: "Admin bloat", "stop the spam notifications", "They give a lot of popup" | reviews of [Converter for Media](https://wordpress.org/support/plugin/webp-converter-for-media/reviews/?filter=1), [Imagify](https://wordpress.org/support/plugin/imagify/reviews/?filter=1) | No notices outside our screen (STANDARDS N1); one screen |
| P6 | Makes images bigger (a common cause is keeping a converted file that is not smaller) | research file, from memory of the category; **not yet backed by a quote** | A copy is kept only if smaller (F2) |

## 4. Competitors and our angle

Read 2026-12-25 from the WordPress.org plugin API and the first page of 1 and 2 star reviews.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [EWWW Image Optimizer](https://wordpress.org/plugins/ewww-image-optimizer/) | 1,000,000+ | 2026-12-04 | 4.8/5 (1,849) | Broad optimiser, well rated | A full optimiser, much more than conversion |
| [Imagify](https://wordpress.org/plugins/imagify/) | 900,000+ | 2026-12-21 | 4.3/5 (1,661) | Large user base | Reviews: paid wall, slow bulk, "Killed my site" (§3) |
| [Smush](https://wordpress.org/plugins/wp-smushit/) | 900,000+ | 2026-12-09 | 4.8/5 (6,054) | Large user base, well rated | Not read in depth |
| [Converter for Media](https://wordpress.org/plugins/webp-converter-for-media/) | 500,000+ | 2026-12-07 | 4.9/5 (1,115) | Server-side conversion, originals untouched, one-click bulk, removes its files on uninstall (its page) | AVIF is in its paid version (its page); reviews: "Admin bloat", "did not convert all images" |
| [ShortPixel](https://wordpress.org/plugins/shortpixel-image-optimiser/) | 300,000+ | 2026-12-24 | 4.5/5 (838) | Large user base | Reviews: "Unlimited plans DO NOT ALLOW AVIF", "Images deleted" |
| [Optimole](https://wordpress.org/plugins/optimole-wp/) | 200,000+ | 2026-12-24 | 4.7/5 (642) | Hosted image service | Not read in depth |
| [CompressX](https://wordpress.org/plugins/compressx/) | 40,000+ | 2026-10-07 | 5.0/5 (204) | Well rated | Not read in depth |

**Our angle in one sentence:** the server-side, no-account way to get WebP and AVIF, with AVIF free, a bulk run that cannot kill a weak host, and a plain list of what it can't cover.

**Parity with the closest competitor's free version.** The closest is Converter for Media (same method: on the server, no outside service). Read from its WordPress.org page on 2026-12-25. Only the description was read, not its code.

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| Converts the whole Media Library to WebP in one run | v0.1 | F3 |
| Converts new uploads automatically | v0.1 | F1 |
| Originals never modified | v0.1 | §6 |
| Converted files kept apart from originals; removed on uninstall | v0.1 (next to the originals, §9) | §14 |
| Browser gets the better format, original as the fallback | v0.1, through `<picture>` markup only | F5 |
| AVIF (their paid version) | v0.1, free, where the server can | F2 |
| Converts images in `/plugins` and `/themes` directories | not doing: only Media Library images | §7 |
| Server rewrite rules (their loader modes) | not doing: markup only, because rules cannot be written on many managed hosts and break behind CDNs | §7 |

**v0.2 parity.** None of the rows above says "later", so the v0.2 write-up adds no row to this table, and it adds no fact about another plugin. The v0.2 features come from the "later" lines elsewhere in this file (§7 v0.2, §11, §15).

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | webp and avif converter |
| Tags (up to 5) | webp, avif, image converter, images, performance |
| Other phrases for the readme | convert images to webp, avif wordpress, webp without cdn, serve webp, imagify alternative |

How these were chosen: from what people type (research file), not measured; no keyword volumes exist. The name is five words (NAMING rule 3), starts with "Performant", has no trademark and not the words "WordPress" or "plugin". "Imagify alternative" appears only as a phrase in the readme, never in a tag (WPORG.md).

## 6. Must never

1. **Never change or delete an original file.** Not the full-size file, not WordPress's own sizes, not the `-scaled` or `-rotated` files, not the metadata WordPress wrote for them.
2. **Never keep a converted file that is not smaller than the file it came from.** It is deleted at once and the image is listed as skipped, with the reason.
3. **Never convert an animated image** (animated GIF, animated PNG, animated WebP). It is skipped, with the reason.
4. **Never send anything off the site.** No outside service, no account, no telemetry (STANDARDS N4). The plugin makes no HTTP request.
5. **Never break an image.** When a converted file is missing, or the format is unsupported, the original is served. The markup is changed only for an image whose copies are recorded.
6. **Never read or decode an image it cannot hold in memory.** The memory guard (§9) skips it with the reason before decoding.
7. **Never run bulk work on a normal page load** and never add work to a page that shows no images (STANDARDS N8, §10).
8. **Never touch images in admin screens, feeds, REST responses or the editor.** Markup is rewritten only on the public front end.
9. **Never fail silently** (STANDARDS N10). Every skip and failure is recorded with its cause.
10. **Never remove converted files of an image the owner did not ask about.** "Remove converted files" acts on the chosen image, or on all when asked.
11. **Never convert on a server that cannot encode the format.** It does not guess; it reads the run-time test (F1).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| WebP and, where the server can, AVIF copies of the original and each size WordPress made | yes |
| Convert on upload | yes |
| Bulk convert the existing library: one image per step, resumable, cancel | yes |
| Run-time test of what this server can make (WebP, AVIF, neither), shown on the screen | yes |
| Skipped list with reason (animated, not smaller, too large for memory, unsupported, error) | yes |
| Serve through `<picture>` with AVIF and WebP `<source>` elements, original `<img>` as the fallback | yes |
| A plain list of what is not covered, on the screen | yes |
| Remove converted files for one image, and for all | yes |
| Quality setting (one number for WebP, one for AVIF; sensible defaults) | yes |
| WP-CLI: `wp webp-avif convert`, `status`, `remove` | yes |
| Copy diagnostics (CORE C8) | yes |
| Delete converted files when an attachment is deleted | yes |

**Not doing (v1), and why:**
- **Server rewrite rules** (Apache, nginx): cannot be written on many managed hosts and break behind CDNs. Markup only.
- **CSS backgrounds, plain `<img>` tags printed by builders or themes outside WordPress's image functions, hotlinks, images in custom fields:** these stay as the originals. The screen says so (F5).
- **Animated images:** skipped (§6.3).
- **Resizing, compressing originals, or any change to JPEG or PNG:** not this plugin's job and a risk to originals.
- **Converting `/themes` and `/plugins` images:** only Media Library images.
- **Outside conversion services or a CDN:** none (§6.4).
- **Lazy-load, CDN or cache-plugin settings:** we do not touch other plugins (STANDARDS N9).

**v0.2 additions** (from the lines of this file that say "later", "not in v0.1" or "to add in a follow-up"). Each needs no outside connection, no dependency, no new personal data and no new stored data.

| Capability | In v0.2 | Where |
| --- | --- | --- |
| **v0.2** WP-CLI over a whole multisite network: `wp webp-avif convert --network` and `status --network` (the "network-wide bulk" §11 leaves out of v0.1) | yes | F10 |
| **v0.2** The "Not covered" list names the custom HTML widget (§15.6) | yes | F11 |

**Decided by Mike (#113, 2027-01-01):** `remove --network` is in v0.2 (see §15.9); a network-admin screen for network-wide bulk is not now (it needs a network option, so it would change uninstall; revisit after `convert --network` ships and someone asks). **Settled, not open:** a strip-EXIF option (no, §15.4); converting `/themes` and `/plugins` images and server rewrite rules ("Not doing (v1)" above, and the §4 parity table). The "Not doing (v1)" list above stands.

## 8. User flows and acceptance criteria

1. **F1. See what this server can do.** Open the screen.
   - [ ] Given a server whose image library can encode WebP but not AVIF, when the screen opens, then it says "This server can make WebP. It cannot make AVIF." and offers WebP only.
   - [ ] Given a server that can make neither, then the screen says so, with the cause (library, version) and a "Learn more" link, and no conversion runs.
   - [ ] Given the result of the test, then it comes from a real test encode of a tiny built-in image, run when the screen opens or on "Test again", and stored for 24 hours; never run on a front-end page load.
2. **F2. Convert on upload.** Upload an image.
   - [ ] Given a JPEG upload on a server that can make WebP and AVIF, when WordPress finishes making its sizes, then each of the original and every size has a `.webp` and a `.avif` copy next to it (for example `photo-300x200.jpg.webp`), recorded in the attachment's meta.
     When WordPress scaled a large upload, the `-scaled` file is the original that gets copies; the pre-scale file (`original_image`) is never served, so it gets none.
   - [ ] Given a converted copy that is not smaller than its source, then it is deleted, nothing is recorded for that format and size, and the skip reason is "not smaller".
   - [ ] Given an animated GIF, then nothing is made and the skip reason is "animated".
   - [ ] Given a PNG with transparency, then the WebP and AVIF copies keep the transparency.
   - [ ] Given a JPEG with EXIF orientation, then the copies show the same way up as the original.
   - [ ] Given a CMYK JPEG, then the copy is made without wrong colours, or the image is skipped with the reason "colour profile"; never a wrong-coloured copy.
   - [ ] Given the upload is a non-image (PDF, video), then nothing runs.
3. **F3. Convert the existing library.** Screen → "Convert all".
   - [ ] Given 5,000 images, when "Convert all" runs, then each step handles exactly one attachment (all its sizes), the page shows progress (done, skipped, left) and the run finishes without a PHP time-out.
   - [ ] Given the PHP limit is reached or the request fails mid-run, when the owner returns, then the run resumes from the first unfinished attachment and no attachment is converted twice.
   - [ ] Given an image whose decoded size would not fit in the available memory (§9), then it is skipped with the reason "too large for this server's memory" before it is decoded, and the run goes on.
   - [ ] Given the owner presses "Cancel", then the run stops after the current image and nothing is left half-written.
   - [ ] Given the run is finished, then the skipped list shows each image with its reason, grouped by reason.
4. **F4. Read the skipped list.** Screen → "Skipped".
   - [ ] Given skipped images, then each row shows the image, the reason in plain words and, where one exists, a fix.
   - [ ] Given a skipped image that the owner replaced, then it is tried again on the next run.
5. **F5. Serve the right file.** A visitor opens a page with images.
   - [ ] Given an image output by WordPress's image functions (`wp_get_attachment_image`, post content images, featured images) with recorded copies, when the page renders, then it is wrapped in `<picture>` with an AVIF `<source>` first, a WebP `<source>` second (each with a `srcset` that lists the converted size files in the same widths as the original `srcset`, and the same `sizes`), and the original `<img>` unchanged inside.
   - [ ] Given an image with no recorded copies, then the markup is not changed.
   - [ ] Given an image already inside a `<picture>`, then it is not wrapped again.
   - [ ] Given the page is an admin screen, a feed or a REST response, then nothing is rewritten.
   - [ ] Given a browser that supports neither format, then it shows the original `<img>`.
   - [ ] Given the `<img>` has `class`, `loading`, `width`, `height` and `data-` attributes (lazy-load, zoom and lightbox hooks), then they remain on the inner `<img>` unchanged.
   - [ ] Given a WooCommerce product gallery, then zoom and lightbox still work (a Playwright test).
   - [ ] Given the screen's "Not covered" list, then it names CSS backgrounds, plain `<img>` tags from builders, hotlinks and images in custom fields.
6. **F6. Remove converted files.** Attachment screen or main screen → "Remove converted files".
   - [ ] Given one image, when the owner removes its converted files, then only that image's `.webp` and `.avif` files and meta are removed and the original is untouched.
   - [ ] Given "Remove all", when confirmed, then every converted file in the uploads folder that the plugin recorded is removed, and the originals are byte for byte the same.
   - [ ] Given an image is deleted from the Media Library, then its converted files are removed with it.
7. **F7. Settings.** Screen → Settings.
   - [ ] Given a quality number outside 1 to 100, then it is refused with a message.
   - [ ] Given "Convert on upload" is switched off, then new uploads are not converted.
   - [ ] Given the owner has no `manage_options` capability, then the screen and every route are refused.
8. **F8. Check the files.** Screen → "Check converted files".
   - [ ] Given a recorded copy whose file was deleted outside the plugin, when the owner runs the check, then that copy is dropped from the record and the page serves the original for that image.
   - [ ] Given a very large library, then the check runs in resumable steps like F3.
9. **F9. WP-CLI.** `wp webp-avif convert`.
   - [ ] Given `wp webp-avif convert --dry-run`, then it lists what it would convert and changes nothing.
   - [ ] Given `convert` is interrupted and run again, then it resumes and does not convert an image twice.
10. **F10. Convert a whole multisite network from WP-CLI (v0.2).** `wp webp-avif convert --network`, `wp webp-avif status --network`, `wp webp-avif remove --all --network`.
    - [ ] Given a network of three sites with the plugin active on each, when `convert --network` runs, then it takes the sites in ID order, switches to each, runs that site's own bulk run (F3: one attachment per step, that site's lock, that site's cursor in its own `perfconv_run`), restores the site, and ends with one line per site: done, skipped, left.
    - [ ] Given `convert --network` is interrupted and run again, then each site resumes from its own cursor, a site already finished is passed in one step, and no attachment is converted twice (F9).
    - [ ] Given a site where the plugin is not active, then it is passed over and the summary says "plugin not active on this site"; nothing is written there.
    - [ ] Given a site whose uploads folder cannot be written, then that site's failures go to its own skip log with the cause (§6.9), the run goes on to the next site, and the command exits with a non-zero code and says which sites failed.
    - [ ] Given a site whose server probe (F1) says neither format can be made, then that site is reported "cannot convert here" with the cause and no conversion runs (§6.11); each site uses its own probe result.
    - [ ] Given `--network` on a single-site install, then the command stops with "This is not a multisite network." and changes nothing.
    - [ ] Given `convert --network --dry-run`, then it lists what it would convert per site and changes nothing (F9).
    - [ ] Given `status --network`, then it prints each site's converted, skipped and left counts, read from that site's record counts, with no conversion.
    - [ ] Given the command is run, then no attachment on any site is read outside the per-step guard (§9 memory guard) and every original is byte for byte the same (§6.1).
    - States: empty (a network with no images: every site shows 0 left); error (above); permission (WP-CLI runs as the server user; there is no web route, so no REST or screen permission is added).
    - `remove --network` (§15.9):
    - [ ] Given `remove --all --network [--yes]` on a network, then it first stops on a single-site install with "This is not a multisite network." (exit 1, nothing written), then asks once, before any site is touched, "Remove the converted copies of every image on every site of this network?" (`--yes` skips it; declining writes nothing on any site).
    - [ ] Given `--network` without `--all`, or with attachment IDs, then it stops with exit 1 and "Use --all with --network: attachment IDs belong to one site." and changes nothing.
    - [ ] Given three sites with the plugin active on two, then it takes the sites in ID order, one switched at a time and restored in a `finally`, runs that site's own "Remove all" job (F6, that site's lock), and ends with one line per site: `Site <id> (<url>): <n> images done`, or "plugin not active on this site" (nothing written there), or `failed: <message>`. Progress lines start `Site <id>: `.
    - [ ] Given a site whose "Remove all" lock is held by another run, then that site fails alone (logged as `network_site_failed` in its event log), the other sites are done, and the command exits 1 with "These sites failed: <ids>. See each site's event log."; otherwise it exits 0.
    - [ ] Given a site whose probe (F1) says neither format can be made, then its copies are still removed: removing needs no encoder, so the `remove` mode does not check the probe (§6.11 is about converting).
    - [ ] Given the command is run, then only recorded copies and our strays are removed, inside the uploads base (§13); every original is byte for byte the same (§6.1), and `.webp`/`.avif` files next to images we never handled stay.
    - States: empty (a network with no copies: every active site shows "0 images done", exit 0); error (above); permission (as above: WP-CLI only, no web route or screen). No `--dry-run`, as for `remove --all`.
11. **F11. The "Not covered" list names the custom HTML widget (v0.2).** Screen → "Not covered".
    - [ ] Given the screen, when the owner opens "Not covered", then the list also says that images in a Custom HTML widget stay as the owner wrote them (§15.6), in the same plain words as the other entries.
    - [ ] Given a Custom HTML widget with an image, when its page renders, then the image is not wrapped (this is the §15.6 behaviour, kept; a test fixes it so the text cannot become untrue).
    - [ ] Given an editor or subscriber, then the screen and its routes are refused as before (F7).
    - States: the list is static text, so it has no empty or error state. The readme FAQ repeats the same sentence (#96).

## 9. Design

**Engine.** WordPress's own image editor (`wp_get_image_editor`: Imagick or GD). `WP_Image_Editor::supports_mime_type()` tells us whether a format is possible; the test encode in F1 confirms it. The plugin brings no image library. Core's `image_editor_output_format` filter (since WordPress 5.8) exists to map an upload's output format; v0.1 does **not** use it to change what WordPress makes for the originals' sizes, because that would change files WordPress owns. We write separate copies.

**Components** (CORE components C1 to C8, C12 and C13 not listed):

| # | Component | Job | Depends on |
| --- | --- | --- | --- |
| 1 | `Capability\Probe` | Test-encodes a tiny image in WebP and AVIF; stores the result 24 hours | image editor |
| 2 | `Convert\Converter` | Makes one copy of one file in one format with the editor; returns the file or a skip reason | Probe |
| 3 | `Convert\Guard` | Decides before decoding: animated? too large for memory? supported? | Probe |
| 4 | `Convert\SizeCheck` | Keeps a copy only if smaller than its source; deletes it otherwise | Converter |
| 5 | `Convert\AttachmentConverter` | Converts one attachment: the original and every size, all formats; writes the record | 2, 3, 4 |
| 6 | `Convert\UploadHook` | On `wp_generate_attachment_metadata`, converts the new attachment | 5 |
| 7 | `Batch\BulkRun` | The bulk job on the job runner (C5): one attachment per step, progress, resume, cancel; a step that fails 3 times in a row stops the run and logs why | 5, C5 |
| 8 | `Batch\SkipLog` | Records each skip and failure with a reason code (C6) | C6 |
| 9 | `Store\Record` | Reads and writes the per-attachment record in attachment meta | |
| 10 | `Serve\Rewriter` | Wraps `<img>` in `<picture>` on the front end | 9 |
| 11 | `Serve\Scope` | Decides whether this request is a public front-end render | |
| 12 | `Files\Remover` | Removes copies for one attachment or all; used by delete and uninstall | 9 |
| 13 | `Files\Checker` | Resumable check that recorded copies exist on disk | 9, C5 |
| 14 | `Admin\Screen` | The single screen: server support, convert all, skipped, remove, settings, "Not covered" | C3, 1, 7, 8 |
| 15 | `Rest\Routes` | REST routes for the screen | C4 |
| 16 | `Cli\Command` | `wp webp-avif` | 5, 7, 12 |
| 17 | `Core\DiagnosticFacts` | This plugin's facts for the Copy diagnostics block (C8: `Core\Diagnostics` turns sections into text and Site Health fields) | C8, 1, 8, 9 |
| 18 | **v0.2** `Cli\NetworkRunner` | For F10: lists the sites, switches to each, calls 7 and 1 for it (or 12 for "Remove all", which skips the probe), restores the site, and returns one summary row per site. It stores nothing of its own: each site's run state is its `perfconv_run` | 7, 1, 12, 16 |
| 19 | `Admin\AttachmentLinks` | "Remove converted files" on the Media row and on the attachment's own screen (F6); both links use one URL | C3, 12, 14 |

**v0.2 design.** `Cli\Command` (16) gains the `--network` flag and hands the work to `Cli\NetworkRunner` (18). The runner never holds more than one site switched at a time, restores the site in a `finally`, and takes each site's job lock (C5) so two runs on one site cannot overlap. It reads the site list with `get_sites()` in pages, so a network of thousands of sites does not load every site at once. F11 changes only the text of `Admin\Screen` (14). No new option, meta key, table, route or hook; the Data table above is unchanged, so uninstall (§14) is unchanged.

**Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Converted files `*.webp`, `*.avif` | uploads folder, next to each source (`photo.jpg.webp`) | none | yes, every one recorded; then `<source>.webp` and `<source>.avif` next to each source of an attachment that carries our meta (strays whose record was lost). The same names next to other images stay: another converter may have made them |
| Per-attachment record (formats and sizes made, bytes before and after, quality used, time) | post meta `_perfconv_record` | none | yes |
| Per-attachment skip reason | post meta `_perfconv_skip` | none | yes |
| Settings (on upload, WebP quality, AVIF quality, formats on or off) | one option `perfconv_settings`, autoload off | on upload on; WebP 80; AVIF 60 (measured, §15.2) | yes |
| Server support result | transient `perfconv_probe`, 24 hours | none | yes |
| Bulk run state (cursor, counts, cancel flag) | one option `perfconv_run`, autoload off, via the job runner (C5) | none | yes |
| Job locks | options `perfconv_lock_<job>`, autoload off, expire after the step | none | yes, by the prefix `perfconv_lock_`, unless keep data |
| Log of failures | the event log (C6) with retention and row cap | 30 days, 1,000 rows | yes |

Converted files live next to the original with `.webp` and `.avif` appended to the full file name, so the name never collides with a user's own `photo.webp`.

**Memory guard.** Before decoding, read the dimensions from the file header (`wp_getimagesize` or `getimagesize`, no decode). Estimate decoded bytes as width × height × 4 (RGBA), times a factor the developer measures (§15.3). Skip when the estimate exceeds half of the free memory (`memory_limit` minus `memory_get_usage()`, with `wp_raise_memory_limit( 'image' )` called first; the limit is the larger of `memory_limit` and the image limit WordPress grants, `image_memory_limit` on `WP_MAX_MEMORY_LIMIT`; one of them at unlimited does not count while the other is finite, so a raise to unlimited cannot lift the guard). The numbers are set by the developer's test on a 128 MB limit (§15.3); the rule is fixed here: the guard runs before any decode.

**Serving.** `Serve\Rewriter` hooks `wp_content_img_tag` (since 6.0) for content images and the filter on `wp_get_attachment_image` output for the rest. It reads the record by attachment id (no disk access), builds `<source>` elements from the recorded files and the image's own `srcset`, and keeps the `<img>` as it is. It runs only when `Serve\Scope` says "public front end". The plugin writes no server rules and does not read `Accept` headers, so a page cache or CDN that keys on URL serves the same markup to everyone and the browser chooses.

**Known risk of `<picture>`:** a theme's CSS or JavaScript that targets `img` as a direct child of its parent can stop matching. The plugin adds no wrapper styling. The test in F5 (Given the `<img>` has class and `data-` attributes) and the page-builder matrix in §11 check this; where it fails, the screen's "Not covered" list says so. A filter `perfconv_skip_rewrite` lets a developer exclude an image or a template.

**Hooks and REST.** Routes under `performant-image-conversion/v1`, all `manage_options` plus a REST nonce: `GET /status` (probe result, counts), `POST /probe`, `POST /run` (start), `POST /run/cancel`, `GET /run` (progress), `GET /skipped`, `POST /remove` (`{id}` or `{all:true}`), `POST /check`, `POST /settings`. Filters for developers: `perfconv_formats`, `perfconv_quality`, `perfconv_skip_rewrite`, `perfconv_should_convert`. No action or filter takes a path from the request.

**Admin UI.** One submenu under Media ("WebP and AVIF"). One screen with: status header (CORE C3: green/amber/red with cause and fix), "This server can make…", "Convert all" with progress, "Skipped", "Remove converted files", settings, "Not covered", copy diagnostics. Empty state: "Nothing converted yet." Loading state: progress with the image being handled. Error state: cause, fix, and "Learn more".

**Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Capability/Probe` | F1 | administrator |
| `src/Convert/*` (2, 3, 4, 5) | F2, F3, F4 | administrator, author (upload) |
| `src/Convert/UploadHook` | F2 | author, editor, administrator |
| `src/Batch/*` | F3, F4, F9 | administrator |
| `src/Store/Record` | F2, F5, F6, F8 | administrator |
| `src/Serve/*` | F5 | visitor (logged out), administrator |
| `src/Files/*` | F6, F8, uninstall (§14) | administrator |
| `src/Admin/Screen`, `src/Rest/*` | F1, F3, F4, F6, F7, F8 | administrator; editor and subscriber must be refused |
| `src/Cli/Command` | F9 | administrator (CLI) |
| `src/Cli/NetworkRunner` (v0.2) | F10 | administrator (CLI) |
| `src/Settings` | F7, F2, F3 (the options and filters they read) | administrator (screen and REST check it) |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no images | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Front-end page with images: rewrite | +0 extra queries over the same page with the plugin inactive (the record is read from the attachment meta that core already loads per image); 0 disk reads; 0 scripts or styles; added HTML only the `<picture>` and `<source>` elements. Time recorded nightly on the large fixture | PR gate: query count and bytes; nightly: time on 50 images |
| Upload | one conversion pass added to the upload request; the pass is skipped, with a skip reason, when the memory guard fails. Added time is recorded per megapixel and judged at release, not a PR gate | a test on a 12 MP fixture (`UploadTimeTest`); release measure |
| Our admin screen | ≤ 15 queries and ≤ 300 ms on the large fixture (10,000 attachments); counts come from one aggregate query, not a loop | QUALITY.md §5 |
| Background work (bulk, check) | one attachment per step; each step stops by 20 s; at most 50 attachments per request even if time remains | job runner; large fixture nightly |
| Autoload added | < 2 KB (STANDARDS §4.3); both options have autoload off | a test |
| **v0.2** Front-end page, any page | F10 and F11 add no code to any front-end request: the runner loads only under WP-CLI and the new text only on our admin screen. +0 queries, 0 bytes | the same PR gate as the lines above |
| **v0.2** `convert --network` | same per-step limits as Background work above, per site; one site switched at a time; at most one page of sites in memory | a WP-CLI test on a three-site fixture; nightly on a large network is not set until the developer has one (§15.8) |

## 11. Compatibility

- Versions: WordPress 6.8, PHP 8.0 (production profile floors). Needs Imagick or GD with the format; without it the plugin runs but converts nothing and says why (F1).
- Server support by host: to be filled from a test matrix (PHP version × GD or Imagick × AVIF) the developer makes in the ci repo (§15.1). The plugin does not rely on version numbers; it relies on the probe.
- Runs alongside: WP Rocket and other page caches and CDNs (markup differs, not the response); lazy-load plugins and core lazy-loading (`loading` attribute kept on the `<img>`); Elementor and Gutenberg image blocks (images through WordPress's image functions); WooCommerce galleries (zoom, lightbox); other converters and optimisers (see below); Imagify, ShortPixel, EWWW and Converter for Media if still installed (the plugin detects a `<picture>` already present and does not wrap it again; two converters on a site is the owner's choice).
- Page builders that print their own `<img>`: not covered unless they use `wp_get_attachment_image`; the screen says so.
- Multisite: supported per site. Network-activation creates no network tables; each site converts its own uploads. Network-wide bulk is not in v0.1.
- Block editor, classic editor: front-end output only; the editor is never changed (§6.8). Shortcodes and widgets: images they print through WordPress's functions are covered.
- WooCommerce products: HPOS is not touched (no orders). Block checkout is not touched. Product images, galleries and variation images: covered (F5).

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, F2 | PHPUnit `ProbeTest`, `ConverterTest` (real encode, skipped with a named reason where the host lacks the format; each skip reported in the PR) | WebP and AVIF copies are made where possible |
| P2, F3, F4 | PHPUnit `BulkRunTest`, `SkipLogTest` | counts add up: done + skipped = total; each skip has a reason |
| P3, §6.1 | PHPUnit `OriginalsUntouchedTest` (hash every original before and after convert, remove and uninstall) | hashes identical |
| P3, F6 | PHPUnit `RemoverTest`, uninstall leftover scan | no `.webp` or `.avif` we made remains; stray files with those names that we did not make remain |
| P4, F3 | PHPUnit `GuardTest`; large-fixture nightly job on a 128 MB memory limit with a 40 MP image | the 40 MP image is skipped with the reason; no fatal; the run finishes |
| P4, F3 | PHPUnit `ResumeTest` (kill the run after item 3) | resumes at item 4, no repeat |
| P5, §6.8 | e2e: no notices outside our screen; asset-load test | no admin notice off our screen; no assets off our screen |
| P6, §6.2 | PHPUnit `SizeCheckTest` (a tiny PNG that gets bigger as WebP) | the copy is deleted; skip reason "not smaller" |
| §6.3 | PHPUnit `AnimatedTest` (animated GIF, APNG, animated WebP) | skipped with "animated" |
| F2 | PHPUnit `FixtureImagesTest`: PNG with alpha, CMYK JPEG, EXIF-rotated JPEG, a 1×1 image, a very wide panorama | alpha kept; colour right; orientation right; the odd shapes do not fatal |
| F5 | PHPUnit `RewriterTest` (markup in, markup out) | exact `<picture>` structure; `srcset` widths match; attributes kept |
| F5, §6.5, §6.8 | PHPUnit `ScopeTest` | no rewriting in admin, feed, REST, `is_admin()` AJAX |
| F5 | Playwright: a block theme page, a WooCommerce product page with zoom and lightbox, a lazy-load plugin on | images show; zoom works; lightbox works; the browser fetches the AVIF (Chromium) or the original (a browser profile with formats off) |
| F5 | Perf test: page with 20 images, plugin active vs inactive | query count equal; no disk reads |
| F6 | PHPUnit `DeleteAttachmentTest` | copies removed with the attachment |
| F8 | PHPUnit `CheckerTest` | a deleted copy is dropped from the record; the page serves the original |
| F7 | PHPUnit `PermissionsTest` (every route: logged out, subscriber, editor) | refused; no write |
| F9 | WP-CLI test | `--dry-run` writes nothing; resume works |
| STANDARDS N4 | outbound-request logger (QUALITY.md) | zero requests made by the plugin in every flow |
| F10 (v0.2) | WP-CLI test `NetworkConvertTest` on the multisite suite: three sites, one with the plugin inactive, one with an unwritable uploads folder | per-site summary lines; inactive site untouched; failing site named and exit code non-zero; the others converted |
| F10 (v0.2) | WP-CLI test: kill after the second site's first image, run again | resumes per site; no repeat; finished sites passed |
| F10 (v0.2) | WP-CLI test: `--network` on a single site; `--dry-run`; `status --network` | refused with the message; nothing written; counts match each site's record |
| F10, §6.1 (v0.2) | PHPUnit `OriginalsUntouchedTest` extended to every site of the fixture network | hashes identical |
| F10, §15.9 (v0.2) | PHPUnit `NetworkRemoveTest` on the multisite suite: three sites after `convert --network`, one inactive, one with a held lock, one whose probe says no; IDs or no `--all` with `--network`; a declined confirmation; a single site | copies and records gone on active sites; inactive site untouched; originals' sha1 unchanged and a foreign `.webp` kept; locked site fails alone, exit 1; probe ignored; the refusal messages; no site switched when declined; starting site restored |
| F10 (v0.2) | check that `get_current_blog_id()` is the starting site after the command, including after a failing site | the starting site is restored |
| F11 (v0.2) | PHPUnit `RewriterPageTest` case for `widget_custom_html_content`; e2e: the "Not covered" list text | not wrapped; the list names the custom HTML widget |
| F5 (v0.2) | the Playwright WooCommerce gallery spec must run with `WOOCOMMERCE=on` in the nightly job, not skip (§15.5) | the case in §15.5 is answered |

Edge cases to test: empty library; a library with 1 image; an attachment whose file is missing; a read-only uploads folder (error with cause, no fatal); disk full (the copy is removed, a failure recorded); a file name with spaces, Unicode, and `+`; a `.JPG` upper-case extension; an image with an `-scaled` original; a very large `srcset`; an attachment replaced by a "regenerate thumbnails" run (copies are rebuilt or dropped, never stale); a plugin that changes the upload folder; a multisite sub-site; a site on `WP_CONTENT_DIR` outside the web root; two simultaneous runs (a per-job lock).

## 13. Privacy, security and outside connections

- **External requests:** none, of any kind. No telemetry. The readme's "External services" section says "This plugin makes no outside requests."
- **Personal data:** none stored. Image EXIF in the originals is not read, copied or logged beyond what the image library does when it writes a copy. By default the plugin asks the image library to strip nothing and add nothing; whether copies keep the original's EXIF is a developer question (§15.4). No privacy exporter or eraser is needed.
- **Capability:** `manage_options` plus a nonce on every route and form (STANDARDS §3.1). Uploading by an author triggers conversion on the upload request through core's own hook; no extra capability is granted.
- **Files:** converted files are written only into the uploads folder, next to the source it came from, and only to a path built from the attachment's own recorded file (never from request input; STANDARDS §3.7). The remover deletes only paths it recorded, and checks that each path is inside the uploads base directory after `realpath`.
- **Escaping:** `<source>` `srcset` and `type` values are built from recorded data and passed through `esc_url` and `esc_attr`.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** creates no table, no folder. Activation checks the PHP and WordPress floors (C1) and runs nothing else. It adds no notice (design-guidance 6).
- **First run:** nothing is converted until the owner presses "Convert all"; upload conversion is on from install. This is the owner's choice: the screen says it.
- **Upgrade:** versioned, idempotent migrations (C12). v0.1 has none. A later version that changes the record shape migrates it in resumable steps.
- **Deactivate:** removes the rewriting (the page returns the original markup). Keeps converted files and records. A run in progress is paused and resumes when the plugin is active again. Nothing is lost.
- **Uninstall:** removes every converted file we recorded (and our strays, §9), attachment by attachment in pages of 200 IDs in the one uninstall request, before it removes all `_perfconv_*` meta, both options, the transient and the log, unless "keep data" is ticked. With "keep data", the files stay on disk but with no plugin they are not served. A scan for leftovers (STANDARDS §5.3) is a test. Originals are never touched.

## 15. Open questions

1. **Which server setups can make WebP and AVIF?** The research states GD and Imagick version needs "from memory". The developer builds a test matrix (PHP × GD or Imagick × AVIF) in the ci repo and records the result in this section. Resolver: the developer, first issue.
2. **Default qualities (WebP 80, AVIF 60).** Answered by `tests/phpunit/QualityDefaultsTest.php` (#58); the defaults stay. Measured through `Convert\Converter` on the dev image (PHP 8.3, GD bundled 2.1.0-compatible, Imagick), per editor: bytes of the copy over bytes of the source, and PSNR against the source (both at no more than 600 px wide; Imagick mean squared error). Rule: the lowest tested quality whose PSNR is at least 38 dB on every photo; when the current default meets it, it stays. Every photo at every tested quality was at least 39.5 dB, so the rule alone would allow WebP 70 and AVIF 50; the defaults 80 and 60 are kept as the middle of the range, with a margin on small images. The screenshot and the alpha PNG are reported, not used to choose. Table (ratio / PSNR dB):

   | Image | WebP 70 | 75 | 80 | 85 | AVIF 50 | 55 | 60 | 65 | 70 |
   |---|---|---|---|---|---|---|---|---|---|
   | photo.jpg, GD | 0.34 / 44.5 | 0.36 / 44.7 | 0.42 / 46.1 | 0.50 / 47.1 | 0.15 / 43.4 | 0.18 / 44.5 | 0.22 / 45.5 | 0.25 / 46.4 | 0.30 / 47.2 |
   | photo.jpg, Imagick | 0.34 / 44.5 | 0.36 / 44.7 | 0.42 / 46.1 | 0.50 / 47.1 | 0.13 / 43.8 | 0.16 / 44.9 | 0.20 / 46.0 | 0.23 / 47.1 | 0.27 / 48.1 |
   | panorama.jpg, GD | 0.31 / 49.4 | 0.32 / 49.7 | 0.37 / 50.7 | 0.44 / 51.6 | 0.12 / 48.0 | 0.15 / 49.1 | 0.18 / 50.1 | 0.21 / 51.5 | 0.24 / 52.4 |
   | panorama.jpg, Imagick | 0.31 / 49.4 | 0.32 / 49.7 | 0.37 / 50.7 | 0.44 / 51.6 | 0.11 / 48.7 | 0.14 / 50.0 | 0.16 / 51.5 | 0.19 / 53.2 | 0.21 / 54.8 |
   | exif-rotated.jpg, GD | 0.35 / 42.2 | 0.37 / 42.2 | 0.44 / 43.6 | 0.50 / 44.3 | 0.22 / 39.5 | 0.23 / 40.4 | 0.24 / 40.6 | 0.29 / 41.0 | 0.35 / 41.7 |
   | exif-rotated.jpg, Imagick | 0.37 / 42.2 | 0.39 / 42.2 | 0.45 / 43.6 | 0.52 / 44.3 | 0.31 / 39.7 | 0.34 / 40.2 | 0.36 / 40.8 | 0.40 / 41.5 | 0.44 / 41.7 |
   | alpha.png, both | 1.43 / 44.3 | 1.47 / 44.8 | 1.59 / 45.1 | 1.69 / 45.3 | 1.10 / 39.7 | 1.11 / 39.8 | 1.12 / 39.9 | 1.13 / 39.9 | 1.15 / 39.9 |
   | screenshot.png, both | 2.13 / 41.8 | 2.19 / 41.9 | 2.32 / 40.3 | 2.49 / 43.0 | 0.43 / 44.1 | 0.43 / 44.7 | 0.44 / 44.9 | 0.44 / 45.6 | 0.44 / 45.7 |

   (alpha.png and screenshot.png rows: the GD AVIF figures; Imagick's are within 0.2 dB, and its screenshot AVIF ratio is 0.25.) For the flat PNGs the WebP copy is larger than the source at every tested quality, and the AVIF copy of `alpha.png` is too, so the size check (§7) discards them; that is the rule working, not a default to tune. Found while measuring: core resets the editor's quality to its own default when the output type differs from the source, inside `save()`, so the quality setting had no effect before #58; `Converter` now keeps it through the `wp_editor_set_quality` filter, and a test fails if it stops working. To regenerate the table, run PHPUnit with `PERFCONV_PRINT_QUALITY=1`.
3. **Memory guard factor and floor.** Answered: `Guard::FACTOR` is 2.5. Measured on PHP 8 with GD 2.3.3 and Imagick (peak process memory over width × height × 4, JPEG decode, Imagick also WebP-encoded): 12 MP gave 2.2 (GD) and 4.2 (Imagick); 40 MP gave 1.4 (GD) and 3.3 (Imagick). The 12 MP figures include the fixed cost of the PHP and library baseline, so 2.5 is cautious for GD, the only decoder `memory_limit` bounds (Imagick allocates natively). Not re-run on a 128 MB limit: the guard compares the estimate with half of the free memory, whatever the limit.
4. **EXIF and colour profile in copies.** Answered by `QualityDefaultsTest` (#58), per editor and format, read back with Imagick from a copy of a JPEG that has EXIF and an ICC profile (quality 80):
   - Imagick, WebP and AVIF: EXIF kept, ICC profile kept.
   - GD, WebP and AVIF: EXIF dropped, ICC profile dropped.
   The choice follows §13: the plugin asks the editor to strip nothing and add nothing, so the copy has whatever the editor keeps. Originals are never touched. The readme FAQ "Do the WebP and AVIF copies keep EXIF data?" says so. A strip-EXIF option is not in scope (§7).
5. **How often does the `<picture>` wrap break a builder, lazy-load plugin or lightbox?** A test against the top builders and lightboxes decides the "Not covered" list. Resolver: the developer, who writes the text. Answered for three cases by `tests/e2e/serve.spec.ts` (#56), one line each:
   - Block theme with core's "Expand on click" lightbox: nothing breaks; the browser fetches the AVIF and the lightbox opens.
   - WooCommerce gallery zoom and PhotoSwipe lightbox: nothing breaks. Run with WooCommerce active (`WOOCOMMERCE=on`), `tests/e2e/serve.spec.ts` passed, not skipped: the browser fetches the AVIF, zoom shows and the PhotoSwipe lightbox opens (#97).
   - Lazy-load that moves the inner `<img>`'s `src` and `srcset` to `data-` attributes and restores them on scroll: nothing breaks; the image is visible and the AVIF is fetched.
   The "Not covered" text stays as #37 wrote it.
6. **Does `wp_content_img_tag` see the images in classic-editor content and widgets?** Answered by `tests/phpunit/RewriterPageTest.php` (#57), one line each:
   - Classic-editor `<img class="wp-image-<id>">` in post content: wrapped (core runs the img tag filter in `the_content`).
   - Text widget (`widget_text_content`): wrapped, because core runs the img tag filter on that filter too.
   - Custom HTML widget (`widget_custom_html_content`): not wrapped; the image stays as the owner wrote it. The "Not covered" list names it on the screen and in the readme FAQ (#96).
   - `[gallery ids="…"]`: wrapped.
7. **Does core already output WebP sub-sizes or AVIF in a way that overlaps?** Answered by reading core 7.2 in the dev image, and by `tests/phpunit/OutputFormatTest.php`. Core's default does not overlap: `wp_get_image_editor_output_format()` (`wp-includes/media.php`) returns only HEIC/HEIF to JPEG, so a JPEG or PNG upload gets JPEG or PNG sub-sizes, and core writes no WebP or AVIF unless a plugin or theme asks. The ask is the filter `image_editor_output_format` (a map from source mime to output mime). `WP_Image_Editor::get_output_format()` applies it inside `save()` and `make_subsize()` of both editors (`class-wp-image-editor-gd.php`, `class-wp-image-editor-imagick.php`), and `wp_create_image_subsizes()` / `_wp_make_subsizes()` in `wp-admin/includes/image.php` also read it to decide whether to convert the "full" file. With a map such as `image/jpeg` to `image/webp`, the attachment stays `image/jpeg` but its sub-sizes are written as `-WxH.webp`. Our code is safe in that case: `Converter` saves with an explicit `image/webp` or `image/avif` and a `.webp` or `.avif` file name, and the filter has no entry for those types, so it does not redirect our output; the plugin does not use the filter (§9 Engine). A `.webp` sub-size is converted like any source: its `.webp.webp` copy is deleted by the size check unless smaller, its `.webp.avif` copy is kept when smaller, and the Rewriter lists in each `<source srcset>` only sizes with a copy in that format. The test proves, on that setup, that no file WordPress wrote changes, no kept copy is as large as its source, every size has a copy or a skip reason, and the `<picture>` lists only files that exist with the inner `<img>` unchanged. Where an attachment is itself `image/webp`, it is not a candidate type (`Guard::is_candidate`) and is left alone.
8. **(v0.2) How big a network will `convert --network` meet?** No large multisite fixture exists. The developer builds one (for example 200 sites of 50 images) and records time and memory here; the per-step rules in §10 do not depend on the answer. Resolver: the developer, in the F10 build issue.
9. **(v0.2) Should `remove --network` exist?** Decided by Mike (#113): yes, in v0.2 after `convert --network`. It asks for confirmation (`--yes`, or the interactive prompt `remove --all` already uses), prints the same per-site summary and restores the site the same way as `convert --network` (F10), and never touches originals (§6.1). A network-admin screen is not now.

## 16. Sources

- WordPress.org plugin API `plugin_information` and `query_plugins`, 2026-12-25: the slug and the competitor figures in §4.
- Converter for Media's WordPress.org page (description read through the plugin API), 2026-12-25: the parity table.
- `https://wordpress.org/support/plugin/<slug>/reviews/?filter=1` and `filter=2`, for imagify, shortpixel-image-optimiser and webp-converter-for-media, 2026-12-25: §3.
- WordPress developer reference, 2026-12-25: [`image_editor_output_format`](https://developer.wordpress.org/reference/hooks/image_editor_output_format/) (since 5.8.0), [`wp_content_img_tag`](https://developer.wordpress.org/reference/hooks/wp_content_img_tag/) (since 6.0.0), [`wp_calculate_image_srcset`](https://developer.wordpress.org/reference/hooks/wp_calculate_image_srcset/) (since 4.4.0), [`WP_Image_Editor::supports_mime_type`](https://developer.wordpress.org/reference/classes/wp_image_editor/supports_mime_type/) (since 3.5.0).
- Factory: `research/performant-image-conversion.md`, `research/PRODUCTION_PROFILE.md`, `STANDARDS.md` §3 to §5, `CORE.md`.
