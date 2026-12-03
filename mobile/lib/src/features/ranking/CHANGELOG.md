# Changelog

Every released version of this feature in the app, newest first. It matches the server feature `ranking` of the same number.

## [1.8.1] - 2026-11-29
- A third look of the ranking page, `naddy` (the Naddy Star theme's, `ranking.board`): the boards in one light row (the open one under a bar) with the prizes gift at the end, a gold period capsule (day, week, month; no hour), the first place under a wide frame, the second and third on a blue and a rose card with their own frames, dark rows with a gold edge, the reader's own gold bar pinned under the list, the figures short (`5.6M`, `1.4K`) with the board's unit icon. Every picture is one file in `assets/images/naddy_*.webp` (the three frames, the two cards, the stage behind, the gift): replacing the file is the whole change, and a picture the panel uploaded for the same place (`ranking.frame.<board>.<place>`, `ranking.background.<board>`) is drawn instead of it. The other looks are not touched. It needs server Ranking 1.8.1 (the look is declared there and the theme chooses it)

## [1.7.2] - 2026-11-27
- No video in the ranking (owner decision): the background behind the podium is a picture again, and a link the panel kept that is an mp4 (an old upload) is not played or drawn, the bundled stage stays. It goes with server Ranking 1.7.2

## [1.7.0] - 2026-11-26
- The background behind the podium of a board can be a video: when the panel kept an mp4 for `ranking.background.<board>` the page plays it in a loop, without sound and without taking the audio of anything else, over the bundled stage; the stage stays until the first frame is on screen and comes back if the video cannot be opened or breaks. A picture is drawn as before. It needs server Ranking 1.7.0 to be uploaded

## [1.6.2] - 2026-11-24
- The prize button: a cup in the top bar of the ranking page (an icon the panel can swap, `ranking.header.prizes`), drawn only for a board the server has prizes for, which opens a sheet of the places and what each is paid for the period that is open (the hourly tab shows the day's). A server without the prizes (404) or an answer that is not theirs shows no cup; a failure that may pass (no network, a timeout, a server error) is not kept as "no prize" and the board is asked again the next time it is opened. Numbers are read whether the server sends `3`, `3.0` or `"3"`
- The couples (CP) board is no part of the ranking (owner decision: the couples have their event): its style slot 6, its background picture and colour and its prize board are gone, and the tab it used to register is the CP feature's own to remove

## [1.6.0] - 2026-11-24
- The three frames of the podium of the unified page are pictures the panel can swap (`ranking.frame.<wealth|charm|games|lucky>.<first|second|third>`, declared by the server feature of the same number): a link in `app_icons` of `/config/settings` is drawn in place of the bundled frame, at the same place and size; no link (or a server that does not send it) keeps the bundled frame. The classic look keeps its own animated frames
- The background behind the podium is a picture the panel can swap for each board (`ranking.background.<wealth|charm|games|lucky>`), the same in every period: it follows the board open (and the one being swiped to), and a board with no upload keeps the stage the app ships

## [1.4.0] - 2026-11-12
- The trophy button of the home header is an icon the panel can swap (`ranking.header.ranking`, declared by the server feature of the same number): the upload is painted in the header's ink over the header's own glyph, or the trophy of the font, which stays under it until the upload has loaded. The cards and the stars strip draw no picture, so they declare no key

## [1.3.7] - 2026-11-12
- The ranking page is a look of the themes (`ranking.board`, declared by the server feature of the same number): `classic` (the first design: each board over its own colour and pictures, three plates on the podium, a white sheet; what an install draws until a theme chooses) and `unified` (one design for every board). `OldRankScreen` and its files, assets and colours are back from before the unified page replaced them; no other behaviour changes.

## [1.3.0] - 2026-11-06
- The ranking knows no room (owner 2026-11-06): the rooms board, its four fetches and states, the room star of the home strip, the room rows of the podium and the list, the tap that entered a room, and the room's pictures, frames and coin are gone. The boards start at wealth. Matches the server 1.3.0, which no longer serves the two room boards.

## [1.2.35] - 2026-11-05
- On the podium of both skins the step to pass and the total are followed by the mark of their board (coin, heart, room coin, game pad), as on every row below; the places handed `null` and lost it.
- The label of a standing ("To pass above", "My total") is measured after its figure: the figure is written whole and the label takes the rest of the row, and on a podium card the label sits over the figure with no colon (the kit's standing label; it used to cut the label to "To pass abo...").
- The period pills take the kit's accent role for their fill and the ink on it, not the panel's raw primary. Nothing changes on a screen; a scan keeps the raw read out of the feature.
- The board panel runs down to the bottom of its page. On Room (no "you" row under it) a board with few rows ended its panel at a fixed height and left a 53dp band of the picture's black foot under it; the panel now fills what is left of the page (`ranking_panel_fills_page_test.dart`).

## [1.2.34] - 2026-11-04
- The stars carousel of the home page writes its four titles in the dark ink over its pictures, the same in the light and the dark look: the pictures are fixed art (pink, orange, green, sky), and the titles were in the page's own ink, which in the dark look is light and read 1.4 to 2.6:1 on them. They now read at least 4.5:1.
- The captions of the two home cards (wealth and charm rankings) are written on a plate of the kit's scrim colour: straight on the blue and purple pictures the white read 3.1 to 4 around the letters, on the plate at least 4.5:1.

## [1.2.33] - 2026-11-04
- The previous skin's podium writes each name on a plate of the board's own colour, with the ink computed from that colour (the glow it used to be written on did not cover the text, and white on it was 1.4:1 in the yellow identity); the row numbers of its list read on the white sheet in the dark look too (they were 2.1 to 2.3:1).
- The "You" chip on the reader's own row is a layer laid away from its ink, so it reads (at least 4.5:1) on every board colour; it was a layer of the ink and fell to 3.3:1 on some.
- The Room board, opened first in a session (the home card), shows the Room picture; it came up with another board's picture for the whole visit. The picture nothing used any more is gone.
- The header (title, back arrow, tab row, period pills) is written over a dark veil that fades out under the pills, and every tab label is the solid white ink: the unselected ones were half ink, and the pictures run from near white (the Room hall) to gold, so the title and tabs read 1.1 to 3:1. Over the worst picture there can be the veil leaves the ink 5:1.
- A board nobody is on says so in both skins. The unified skin's panel used to stand empty under three blank places; the previous skin's sheet had the message but wrote its icon and words in the look's light greys in the dark look (1.1:1 on the white sheet). Both write it in inks computed for their own surface. The "Not ranked yet" line of the reader's own row is solid ink (it was at 75%, 3.4:1 on the board colours).
- The two home cards (wealth and charm rankings) have nothing under their pictures: the pictures' corners are cut, and the dark colour that sat under them showed through as four dark squares on the page. The period pills give "Monthly" the room it needs (it faded out in English).
- Arabic: the wealth board and its star say «ثراء», and the one-term lines (diamond, no leading users, to pass above, not ranked yet) say what the rest of the product says.

## [1.2.0] - 2026-10-21
- Removed what nothing used: the couples list of the home stars strip was parsed but no screen read it, and three events no screen sent. Nothing the user sees changed.
