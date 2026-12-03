# Changelog

## [1.1.3] - 2026-11-16
- A picture beyond the 12 that play at once no longer waits as an empty box: a product picture keeps its poster (drawn in its stage when the caller has one), any other box shows its first frame without playing, and starts when a place is free.
- A file that fails to load gives its place back at once (and is not tried again): the pictures behind it all get their turn.
- A box taken out of the page (a pjax visit, a closed modal) stops its observer, clears its player and gives its place back.

## [1.1.2] - 2026-11-16
- The web player gives svga.min.js a canvas of the size of the box (a div made it call getContext on the div: "getContext is not a function" for every animated picture in the panel); a box loads and plays only while it is on screen and stops when it leaves; at most 12 play at once, a box beyond the limit waits for a place; a page that already carries another copy of this player keeps it (no second observer).

## [1.1.1] - 2026-11-12
- Texts only: a comment of the web player no longer reads as a colour literal to the panel guard. No behaviour change.

## [1.1.0] - 2026-11-11
- New port `Modules\AnimatedMedia\Support\AnimatedMedia`, the single source of the animation kinds: `types()` (svga, vap, alpha, mp4, pag, lottie, image), `detect($file)` (by the bytes) and `formOptions($only, $imageKey)` (the options of an animation-type select). The features that had their own lists and copies of the detector (store, medals, badges, emoji, room boom) call it and require this feature.
- `AnimatedMedia::preview($field, $url, $type)`: the preview of an upload field in one line (the picture, or the animation played: svga with its web player, vap / alpha / mp4 as a video; pag and lottie say the preview is not available) with the detected format; it follows the file the admin picks.
- Lottie is a kind: a JSON with fr, ip, op, w, h and layers is detected by its content and stored as `.json`.
- A VAP whose `vapc` box sits inside the track (not at the top level) is detected as VAP.
- The base has a port `App\Contracts\AnimatedMediaPort` and falls back to `NullAnimatedMedia` (still pictures only, `types()` = image, a select hides the animation kinds) when this feature is not installed; this feature binds the real one.
- The image type of the medals and badges (ImageType) takes its label and options from the port.

## [1.0.2] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Default Image, Presentation file, Invalid file. The panel and the API read the same texts from the base. No behaviour change

## [1.0.1] - 2026-10-31
- The web player and its stylesheet load through `slots.panel_assets` instead of `Admin::css/js` from the provider; the detector has its own tests; the Arabic feature text says control panel.

## [1.0.0] - 2026-10-29
- First release: the animation formats leave the base and become a feature of their own. svga (2.x and the legacy 1.x zip), VAP and alpha video, and pag are detected by their bytes and stored under their real extension; the panel draws them in its grids and forms and plays svga in the browser, with the same preview as before. The `ImageType` list and the per-language image upload of the badges moved here as they were. Without it the base accepts images, mp4 and animated webp only, and an animation file is drawn as a plain image.

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.
