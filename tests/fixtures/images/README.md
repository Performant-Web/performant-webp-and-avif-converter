# Fixture images

Committed, not generated at test time (SPEC §12), so every run sees the same bytes and the 40 MP image never has to be decoded to be made. Total is under 2 MB. `tests/phpunit/Lab/Attachments.php` turns them into attachments. They were made once with PHP's GD and Imagick (flat colours, gradients and a few shapes drawn from a fixed seed); nothing here is a real photo.

| File | Size | What it is and how it was made |
|---|---|---|
| `photo.jpg` | 2000×1500 | Photo-like JPEG: gradient, translucent ellipses, blurred (GD, quality 78). Big enough for every default size. |
| `alpha.png` | 400×300 | PNG with a fully transparent background and a half-transparent rectangle (GD). |
| `cmyk.jpg` | 400×300 | CMYK JPEG: an Imagick gradient converted to the CMYK colourspace. |
| `exif-rotated.jpg` | 300×200 (stored) | JPEG with an EXIF Orientation of 6 (rotate 90° clockwise), written as a minimal APP1 segment. |
| `one-pixel.png` | 1×1 | The smallest image. |
| `panorama.jpg` | 6000×400 | Wide JPEG: sine-wave colour bands and ellipses (GD, quality 75). |
| `screenshot.png` | 1200×700 | Flat-colour UI screenshot: dark top bar, white panels, bar chart, rows of GD bitmap-font text (GD, PNG level 9, about 14 KB). Used by `QualityDefaultsTest` (SPEC §15.2); its WebP copy is larger than the PNG, so it is reported, not used to choose a default. |
| `animated.gif` | 64×64 | Three frames (Imagick). |
| `animated.png` | 64×64 | APNG, three frames: `acTL`, `fcTL`, `fdAT` chunks written by hand. |
| `animated.webp` | 64×64 | Animated WebP, three lossless frames: `VP8X`, `ANIM`, `ANMF` chunks assembled by hand from GD's WebP frames. |
| `grows.png` | 64×64 | Four flat colour bands as an 8-bit palette PNG, 131 bytes. GD's WebP copy at its default quality 80 is 144 bytes, and 149 at quality 82. So the copy is larger and must be discarded (SPEC §7). |
| `huge-40mp.jpg` | 7746×5164 | One colour, quality 60 (Imagick). About 230 KB on disk, 40 MP (about 160 MB RGBA) decoded: the memory-guard fixture. |
| `name with spaces +ü.JPG` | 120×80 | Small JPEG with spaces, a plus sign, a non-ASCII letter and an upper-case extension. |
