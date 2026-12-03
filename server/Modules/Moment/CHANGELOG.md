# Changelog - moments

## [1.4.25] - 2026-11-23
- The widening migration 2026_11_17_100000 reads the column type under an alias (data_type as type): MySQL 8 returns DATA_TYPE in capitals and the plain read of data_type gave null there, so the guard InformationSchemaColumnsAreAliasedTest was red. No effect on a server where it already ran; its inventory hash follows.

## [1.4.24] - 2026-11-21
- The word filter checks what a person types on a moment (owner 11-21: no forbidden word in the moments): the text of a new moment (`contacts`) and of a comment, given in the `text.fields` slot. Where the word filter is not installed nothing changes. Tests: `MomentTextFieldsForTheWordFilterTest`.

## [1.4.23] - 2026-11-21
- Safety: a gift on a moment (`POST api/moment/{moment_id}/gift`) now obeys the admin's emergency stop (setting `close_open_gifts`) as the general gift send does: stopped, or a switch nobody wrote, answers 422 `Send gift stopped by admin` before the moment is looked up, priced, charged or written. It is the only gift send in the moments feature. Tests: `MomentGiftStopSwitchTest` (stopped, missing, open).

## [1.4.22] - 2026-11-17
- `POST api/moment/{moment_id}/gift`: a total price (gift price x `num`) above 9,000,000,000,000,000 answers 422 before anything is charged or written (checked as `num > intdiv(9e15, price)`, so the product is never formed past an integer); the largest total that fits is still paid.
- Tests: MomentGiftRealSendTest sends through the real gifts feature (one charge, 9e15 gifts of one coin, totals past 9e15 refused with no charge and no row, the largest total paid, a bag send spends no coins and takes units from the bag).

## [1.4.21] - 2026-11-17
- Owner rule 11-16 (an amount holds 9e15): `moment_user_gifts.num` (how many of the gift one send carried) is BIGINT, still signed and without a default (migration `2026_11_17_100000_widen_moment_gift_number_to_bigint`: the rows are copied first, id and num, into `f_moments__gift_num_backup_20261117`, none for an empty table or when the copy exists; a second run changes nothing; `down()` keeps the wide column). Every other coin, gift-count and view column of the feature was already BIGINT; `f_moments__scores.points` and `.score` are ranking scores (double, decay with age), excluded by the owner's decision, and the like, comment and share counters count people.
- `POST api/moment/{moment_id}/gift`: `num` above 9,000,000,000,000,000 (`MomentGiftRecord::MAX_NUMBER`) answers 422 before anything is charged or written (a digit string past the integer range included); 9e15 goes through.
- Tests: MomentGiftNumberHoldsBigNumbersTest (100 billion and 9e15 saved, counted in `gifts_n` and the coins, and read back by the feed card; 9e15+1 refused with no send and no row; the column type), MomentGiftNumberMigrationTest (the old INT copied then widened, values kept, twice changes nothing, `down()`, an empty table has no backup).

## [1.4.20] - 2026-11-16
- No notice to yourself: the author liking or commenting on his own moment gets no push and no inbox row (`MomentNotifier::like` and `comment` return first when the moment's author is the sender).
- One like notice for each (liker, moment): like, unlike, like again sent two notices; now `MomentNotifier::like` stays silent when the author already has the `moment_likes` inbox row of this liker for this moment. Chosen over replacing the old row because the Notifier's `replace` option matches by person, event and sender only (not by moment), so it would overwrite the notice of another moment of the same liker; a silent skip keeps each moment's own row and costs one indexed lookup. A like on another moment of the same author is still its own notice.
- Tests (MomentNotificationsThroughNotifierTest, through the real routes `POST /api/moment/{id}/like` and `/comment`): the author on his own moment gets nothing; like, unlike, like again gives one row and one push, and a second moment its own.

## [1.4.19] - 2026-11-15
- The comment, the like and the gift on a moment are events of the notification system (`slots.notification_types`: `moments.comment`, `moments.like`, `moments.gift`) sent only by `Notifier::sendSafely` (the comment, the like or the paid gift is already saved when the notice goes, so a failing notice is logged and never undoes it). Three types the user switches in his notification settings (`moment_comments`, `moment_likes`, `moment_gifts`, named in Arabic and English) and three templates the admin edits on the templates page; the message types the app reads are the same (`moment-comment`, `like-moment`, `send-moment-gift`) and so are the push data (`moment_id`, the sender's or the gift's picture) and the inbox row (the sender, and the sender's picture on the gift). The requirement `base:notifier@1` is declared.
- Changed wording: the like was always written in Arabic whatever the language of the author, and its Arabic and English texts said "reacted"; now each notice is written in the language of its reader (comment: "X commented on your moment", like: "X liked your moment", gift: "X sent you G on your moment"); the push no longer depends on whether the SENDER is signed out (it was tested on the wrong user), it follows the reader (a signed-out reader gets the inbox row and no push).
- The nine panel permissions are named by translation keys (`moments::feature.permission_*`) with Arabic names in `ar.json`; the Moment block of `tests/baselines/feature-notifications-permissions.json` is removed (it was 3 raw sends and 9 permissions without a name). The dead `api.php` texts of the three notices and their `lang-moves.json` entry are removed.
- Tests: MomentNotificationsThroughNotifierTest (templates and types, the three notices in two languages with their exact push and inbox values, the exact arguments the Notifier is handed, a failing sender is swallowed, no raw sender in the notifier, permission names); the old facade-mock test of the three messages in MomentBaseAnswersTest is replaced by it.

## [1.4.18] - 2026-11-15
- Tests only (MomentFeedQueryCountTest): each read of the feed starts as a request of its own also for what the features keep per request (`app()->forgetScopedInstances()`, as the VIP gate's cache is already forgotten): the worn special ID of the users a card had read was kept, so the nine cards were counted one statement more than the one card on a tree with the special ID feature (18 against 17), a difference a production request does not have. The counting tests are also tied to the agencies' preload: without the `user_types` key of `Moment::authorWith()` the nine cards cost 34 statements against 18 and both are red.

## [1.4.17] - 2026-11-14
- The feed reads the VIP privileges and the agency types of its authors once for the page, not once for each author: `Moment::authorWith()` also asks the `user_types` key (the agencies' preload of the charge agency) and `MomentFeed::decorate` calls the `privileges_preload` key with the page's author ids before the cards are built. A key nobody registered (VIP or agencies not installed) does nothing, so the feed runs the same without them. Nine cards cost the statements of one card again (they cost 38-39 against 14 once VIP and agencies read for each author). Tests (MomentFeedQueryCountTest): nine cards of nine authors cost the statements of one card (a request of its own, the VIP gate's per-process cache is forgotten before each read); the nine authors' privileges cost at most the preload's two statements; the feed asks the `user_types` preload (a probe stands in when agencies are not installed). Without the `privileges_preload` call or the `user_types` key these two are red.

## [1.4.16] - 2026-11-14
- The gift on a moment asks `num` for a whole number of 1 or more before anything is sent: an array (`[1]`), a fraction, a negative or text is refused with 422 and no coins move (it used to send first and answer 500 when it wrote the reply).
- Tests: a friend whose id is smaller than the viewer's is marked a friend (the second side of the friendship row, which every earlier test left unused); the level badges of nine authors with real receiving and sending levels are each their own and cost the statements of one (they fail if the `level` column leaves the badges' preload); the author who wears a VIP icon (pack 10) and a frame (pack 4) shows both on the feed card (MomentFeedAuthorVipIconTest: it is red until the store's `profile_active_packs` asks for kind 10 too, which is the store's line).
- The number of gifts a moment has collected is stored (f_moments__scores.gifts_n, a new column with a backfill from the gift rows): moved by one relative statement when a gift is recorded (both routes of a gift end in MomentGiftRecord::write), mended by the recount and the rescore. The card's `gifts_count` is read in the statement that reads the moments (a subselect on the primary key), so a page of cards costs no query more and no gift row is added up; without the gifts feature it is still 0. Tests: MomentGiftCounterTest (the count, two gifts at the same moment, the recount, the backfill, the number of statements for 1 and for 9 cards, no gifts).
- The feed reads what its cards say about the viewer once for the page: `is_follow` and `is_friend` of each author come from `followedAmong` and the new `friendsAmong` (one statement each for the whole page) and are put on the author by `MomentFeed::decorate`, so the card (`UserResource`) no longer asks the graph for each moment. Lists that did not go through decorate keep the old per-person question. Test: MomentFeedQueryCountTest (9 cards of 9 authors cost the statements of 1; the flags are still right).

## [1.4.13] - 2026-11-12
- The name of the feature is fixed inside it (owner decision: not part of a theme): the five Arabic texts of the News wording (News, Amazing News!, No news found, No news now. try again!, Unable to share this news.) are removed; the app no longer asks for them.

## [1.4.12] - 2026-11-12
- Tests only: the gift-list test of the inventory starts from a clean table of feature calls (the gifts feature, when installed, owns feed_gifts.find, and a second registration by the moments threw); a new test checks that with both installed the gifts own feed_gifts.* and no moments code registers one. No behaviour change.

## [1.4.11] - 2026-11-10
- The description in the moments list, the user tab and the reports list opens to the whole text when it is longer than the cut (a kit fold with the text in the kit detail list), so the admin can read all of what was posted; 1.4.9 had only cut it. Test: MomentDescriptionCellTest.

## [1.4.10] - 2026-11-10
- Removed: five panel texts nothing reads (Report Moment, addons, delete report, Moment Likes, Moment Comments) from the Arabic and English files.
- Tests: the flow test no longer asserts that the profile table is missing (it takes the profile rows away instead); the reports test makes the Moments menu section it needs when the database has none; the flow test (an install of the moments alone) takes away what the gifts feature answered before it asks for the empty gift list; the three reel gift tests ask for the reels feature (they skip with that reason, they were erroring on the missing table).

## [1.4.9] - 2026-11-10
- Removed: the route GET moments/{id} and its controller method and service method: the app never called it (a shared moment travels whole in the link, and the app opens it from there), so nothing read it. The three tests that used it now read the feed (the card fields, the gift count, the people in a block); the route test counts 15 routes.
- The panel cells of the description, the likes and the comments are the kit's (KitCell::trunc and KitCell::tally) in the moments list, the profile tab and the reports list, not hand-written markup.
- Tests: the file of the followed feed is gone (it asked a repository method that no longer exists).

## [1.4.8] - 2026-11-10
- The migration f_moments_rank_tables fills the scores with its own statements and the numbers written out, and no longer calls MomentScores (a migration holds no application code). It writes exactly what the rescore it called wrote: a database where it already ran is untouched. Test: the migration's fill and the rescore give the same rows (RankTablesMigrationFillEquivalenceTest)

## [1.4.7] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Search by name or ID, Forbidden. The panel and the API read the same texts from the base. No behaviour change

## [1.4.6] - 2026-11-08
- A view renews the points and the score of its moment (one row, no count), so the views of a moment older than the rescore window lift it too, and it can come in through the place for classics
- The place for a classic takes the highest points the person has not been shown this week; it was a weighted draw, so a classic with the most points missed its places by chance

## [1.4.5] - 2026-11-08
- The rescore (every ten minutes) walks only the moments of the last 30 days, in slices of 2000 ids, and counts their counters again so any drift is mended; the missing score rows are added by the same slices (the migration's first pass too), so no statement reads the whole moment table
- A like, a comment, a share or a gift moves its counter by one statement (and renews that row's points and score); it no longer counts the rows from zero
- The feed asks "not shown to this person since" with NOT EXISTS on the shown table, not with a list of ids
- Going back down the migration drops the score and shown tables only; the shares and the gifts' coins stay (they are what people did)
- Tests: two of one author in a page (the number 2), the counters, the rescore window, points and score equal in PHP and SQL, the migration's down

## [1.4.4] - 2026-11-08
- A gift on a moment is checked in one place (MomentGiftRecord::receiver, through MomentAccess) that both the moment's own gift route and the general send pass: the author cannot send a gift on his own moment (422) and a block between the sender and the author refuses it (404), before any coin moves
- A gift taken from the sender's bag earns the moment no coins in the ranking (it spent none now, and a bag can be filled for nothing); a gift paid in coins earns its price x its number. The row under the post and the notice are the same either way
- POST moment/{id}/share answers 404 for a moment that is gone and for a person in a block with its author, and has a throttle of its own (30 a minute)

## [1.4.3] - 2026-11-08
- The moments list page in the panel is titled Moments (اللحظات), the same word as its menu section, where it read «لحظات» under a section in English (the panel audit of 2026-11-08, rows 9 and 64)

## [1.4.2] - 2026-11-08
- Test: a gift through the general send writes the coins like the moment's own route
- The feature's own texts (Resources/lang/<code>.json) are registered by its provider like the other features' (they were not read in the user's language: Moments in the panel menu and the answers of the report came out in English)

## [1.4.1] - 2026-11-08
- The moment is a place the general gift send reaches (gift_place.moment now has send_check, send_record and send_notify), and its gift route and the general send both write the moment's record the same way (MomentGiftRecord::write), so the gift points count whichever way the gift came
- Tests: the gift list test registers the call that says the gifts are there; the gift place test checks the three closures

## [1.4.0] - 2026-11-08
- The feed is ranked over all the moments (no 48 hour window, no followed-first phase): score = points / (age in hours + 2) ^ 1.5, points = likes x 1 + comments x 2 + shares x 3 + views x 0.1 + the gifts by the people who sent one (0.5 each, 20 at most, never by price); every number is a constant of Services/MomentFeedRanking, none is a panel setting
- A refresh draws at random, weighted by the score, from the best 100; a moment shown to the person within 24 hours does not come again while others are left (then the oldest shown first); the pages after the first go on from the same draw, with no repeat
- One place of every 5 is kept for a moment under 6 hours old, one for a classic (the highest points of any age, not shown to the person within 7 days); no author twice in a row, at most 2 in a page
- The score is stored (f_moments__scores, read from an index, renewed on each like, comment, share, gift and every ten minutes by moments:rescore); f_moments__shares (POST moment/{id}/share, once for each person, never the author) and f_moments__shown (what a person was shown)
- The trending strip is gone: GET moments/trending, its texts (Trending now, Last 48 hours) and its cache

## [1.3.10] - 2026-11-08
- Tests only: the credit-failure test fakes the gifts' wallet step with a mock, so it no longer breaks when the gifts change the arguments of that step; the reel cases skip when Reals is not installed

## [1.3.9] - 2026-11-07
- The moment registers itself as a lucky gift place (lucky_place.moment: does the moment exist), so a lucky gift sent on a moment is not refused as a kind nobody owns

## [1.3.8] - 2026-11-07
- The moment registers itself as a gift place (gift_place.moment, ledger column moent_id), the one shape the gifts know a place by

## [1.3.7] - 2026-11-07
- The text on the primary buttons of a moment (Follow, Say Hi) is the kit's onAccent role (4.5 to 1 in dark); the comments' date reads like the moment's own

## [1.3.6] - 2026-11-07
- The follow button on a moment reads Follow, not Followings (the unused Followings key is gone from the moments' Arabic)

## [1.3.5] - 2026-11-07
- The moment detail has no gift list, gift count or gift read without the gifts feature (the server answers an empty list and 0, the app draws no gift section)
- The empty comments and likes tabs have their own words (No comments yet, No likes yet) with our picture and no refresh button; the comment hint is short (Write a comment)

## [1.3.4] - 2026-11-06
- English value of the trending title (Trending, en.json); the searched word is quoted inside one isolate, so the marks stay in place in an Arabic line

## [1.3.3] - 2026-11-06
- Arabic: the results line has the four plural shapes (one, two, 3 to 10, 11 and more)

## [1.3.2] - 2026-11-06
- Round 1 fixes: GET moments/{id} (one moment with the feed's card fields; gone or blocked author is a 404); the feed and the search leave out the people in a block with the viewer; the trending title has its own key (Trending now); Fusha Arabic for the new texts with Arabic plural times; the empty state and no-results texts follow the design

## [1.3.1] - 2026-11-07
- The new moments (app texts): Arabic for the search, the composer box, the trending strip, the empty and no-results states, the relative times and the all-comments line

## [1.3.0] - 2026-11-07
- The new moments (server half): the one feed GET moments/feed paged by a cursor (the followed people's last 48 hours first, then the popular, no repeat), the search GET moments/search (text, first comment, author name, with the total), the trending GET moments/trending (top 10 of 48 hours, cached), one view for each user and never the author's, the card fields (views_count, liked_by_me, is_following_author, first_comment, width and height); the old tabs' types 3 4 5 6 answer an empty page; the profile list's is_like is the viewer's

## [1.2.14] - 2026-11-06
- No room: the report modal show is momentShow (was named after the rooms) and the tests carry no room; guard test MomentsKnowNoRoomTest

## [1.2.13] - 2026-11-06
- The tabs are Follow and Popular: the Latest tab is gone with its feed type 5 (an unknown type now), and the texts Latest and Published on; Recommend is Popular (شائع)

## [1.2.11] - 2026-11-06
- Fix: a moment with a picture is stored with its picture before the post answers (it was a queued job, so the list the phone asks for right after the post had the text and no picture); a failed upload removes the moment and answers Try again

## [1.2.10] - 2026-11-06
- Arabic: Followings says the profile's value (أتابعهم) and Recommend says the themes' value (مقترح): one value per key

## [1.2.9] - 2026-11-05
- The gift list names no level relation: the gifters' level badges come from the levels call, empty without that feature

## [1.2.8] - 2026-11-05
- Moments author card: no room, no level numbers, level badges and the VIP flag asked from the features that own them; Arabic gift counts as label: count; the reel half of the takedown test moved to reals; the profile-tab test restores the tab registry

## [1.2.7] - 2026-11-05
- Arabic: the composer and details titles say moment (the word status is the chat's), the gift count is one key with {count}, hamza spelling

## [1.2.6] - 2026-11-05
- The gift controller names no wallet or gifts class: it catches the base's ToastsItsMessage

## [1.2.5] - 2026-11-05
- Feature notes brought up to date

## [1.2.4] - 2026-11-05
- Two app texts (gifts sent, Published on) have Arabic on the server

## [1.2.3] - 2026-11-05
- The menu migration of 2026-09-05 no longer plants the reels section or the viewer row (rows a server already has are left as they are)

## [1.2.2] - 2026-11-05
- Code only: unused code and comments removed from the API classes (same behaviour)

## [1.2.1] - 2026-11-05
- Fix: a gift on a moment answered 500 on a server without the gifts feature (the ban on sending gifts was named by the route and nobody registers it there); it answers 404 now
- The list of the API routes (API.md) with a test for each route

## [1.2.0] - 2026-11-05
- Panel: the viewer screen (its own stylesheet, script and colours) and the settings page (a number nothing read) are gone; the list of moments opens one moment with its pictures, comments (each removable), likes and, when the gifts feature is there, its gifts. A migration removes the viewer menu row and forgets the settings records of an old server; no moment, comment, like, gift or setting value is touched
- No longer requires the wallet feature; the moments name no other feature in the panel, the texts or the API
- The Reels-named translation keys and the dead web route `/moment` are removed

## [1.1.58] - 2026-11-03
- Code only: the class names, calls and feature names that pointed at the inventory feature now point at mall, where the bag was merged (renamed, same behaviour)

## [1.1.57] - 2026-11-03
- The owner of a moment cannot report it (422, in the user language)

## [1.1.56] - 2026-11-03
- The moment reports page (report-moments) is listed in the Moments section of the panel; it opens on a server with no profile, country or levels feature; the report from the app refuses text longer than 255 and answers in the user language

## [1.1.55] - 2026-11-01
- Code only: the follow, UID and country classes it names moved into the profile module (renamed namespaces, same behaviour).

## [1.1.54] - 2026-10-31
- The profile moments tab follows the moments own browse-moment permission; the agencies permission browse-free-users is no longer declared here

## [1.1.53] - 2026-10-31
- Gift tests run only with the gifts feature; the removed PUT comment route left the ban guard list

## [1.1.52] - 2026-10-31
- Tests that read another feature's tables (follows, reels, the gift log) run only when that feature is installed; the install trial no longer expects a gifts route or a diamonds column

## [1.1.51] - 2026-10-31
- The flow test also reads the gift list of a moment (empty and with a row)

## [1.1.50] - 2026-10-31
- Fix: the feeds (everyone, newest, followed, a user's) answered every moment without its author (name, picture, flags): the user relation is loaded again. Test: the whole flow over HTTP for a user of a moments-only install

## [1.1.49] - 2026-10-31
- Boots without the gifts feature: the gift-log relation is registered through the gifts' ledger call, and the unused MomentUserGift::gift relation (which named a gifts class) is gone

## [1.1.48] - 2026-10-31
- Panel on the kit: no injected styles or scripts, token colours in the viewer, the kit's user cell, buttons and pictures
- Feature name and description in English and Arabic; the user's public number is called ID; the image upload scope is declared
- App Arabic texts live in Resources/i18n/app/ar.json; API and viewer messages are translated and no longer carry exception text

## [1.1.47] - 2026-10-30
- Panel preview removed: tests follow it (no is_preview fixtures, no preview-surface tests)

## [1.1.46] - 2026-10-30
- Panel accounts have no username: the tests sign in and post an e-mail

## [1.1.45] - 2026-10-29
- Neutral wording and comment cleanup from the final base review; no behaviour change.

## [1.1.44] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.1.43] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.1.42] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.1.41] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.1.40] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.1.39] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.1.38] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.1.37] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.1.36] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.1.35] - 2026-10-27
- Names the classes at their new homes (ports moved from the base into their owner features); declares the features it now reads in requires (no behaviour change).
- Reads the base-clean ports from their owning features (new namespaces, optional link declared, inert stand-ins from the owner's Ports::fallbacks()); no behaviour change.
- Base clean wave A: ports, helpers and exceptions that only this feature used moved here from the base (namespaces and references updated).

## [1.1.33] - 2026-10-27
- The level card, the level-up message, the target message, the VIP grant message, the room-boom prize step and the UserCommon forwarders moved to their owners (no behaviour change)

## [1.1.32] - 2026-10-30
- The feature's tests moved from tests/ into Modules/Moment/Tests (file names and test names identical; only the namespace and paths changed).

## [1.1.31] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.1.30] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.1.29] - 2026-10-30
- Its words (lang keys) moved here from the base language files.

## [1.1.28] - 2026-10-30
- Moment images are stored under moments/ (they shared the pictures folder).

## [1.1.27] - 2026-10-25
- The gift and lucky-gift requests, the gift banner and the lucky win banner name the place place_id (room_id is refused).

## [1.1.26] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Moment/Tests (file names and test names identical; only the namespace and paths changed).

## [1.1.25] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.

## [1.1.24] - 2026-10-27
- The description and image windows of the reports open the kit's modal (window.adminModal).

## [1.1.23] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.1.22] - 2026-10-27
- The texts only this feature uses moved here from the base language files (tools/i18n/move-feature-lang-keys.php); same texts.

## [1.1.21] - 2026-10-27
- The old base migration that added the reels and moments menu sections (2026_09_05_190000) moved here, same name and bytes.
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).

## [1.1.20] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.1.19] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.1.18] - 2026-10-26
- The gender, date of birth and personal fields are read from the personal data add-on (user payload parts), not from the profile columns by name; the profile keeps the picture and the bio.

## [1.1.17] - 2026-10-26
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.1.16] - 2026-10-26
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.1.15] - 2026-10-26
- Re-applied on the current base: the follow and visit interfaces live in the social add-on (Modules\Social\Api); the numbers ask Social::graph() and Social::visits(); the social feature is an add-on of the profile.

## [1.1.14] - 2026-10-26
- The base no longer names the follow and visit ports: the follow and visit interfaces live in the social add-on (Modules\Social\Api) and the other features ask it through Social::graph() and Social::visits().

## [1.1.13] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.1.12] - 2026-10-26
- The texts only this feature uses live in its own language files (moved from the base language files, wording unchanged).
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Moment/Tests) and follow the code where it is now; no code change.

## [1.1.11] - 2026-10-25
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Moment/Tests) and follow the code where it is now; no code change.

## [1.1.10] - 2026-10-25
- Its tests moved into the module (Modules/Moment/Tests) from the base's tests/ folder; same tests, no code change.

## [1.1.9] - 2026-10-26
- Re-signed after the base batches were merged together (the moved views, tests and places of this release); no behaviour change of its own.

## [1.1.8] - 2026-10-25
- Wording of a comment only: the base helper it replaces is no longer named.

## [1.1.7] - 2026-10-25
- Its share of a user's total views is added through UserPayload::share('total_views') instead of a FeatureCalls name the base asked.

## [1.1.6] - 2026-10-23
- The panel's Default App Screen Settings offer this feature's tab through PanelSlots 'default_screen.option' (registered here) instead of the base naming it; translation keys only this feature uses moved here from the base's resources/lang.

## [1.1.5] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.1.4] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.1.3] - 2026-10-23
- The two cleanup migrations of its own tables (`2026_10_21_100000_drop_the_dead_moment_counter_columns`, `2026_10_21_100100_drop_the_gifts_key_from_moment_user_gifts`) are listed in `legacy_migrations`: they ran on every server that had the moments, and the installer refused a fresh install over their drops.

## [1.1.2] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.1.1] - 2026-10-23
- The backup copy in `2026_10_21_100000` is `CREATE TABLE IF NOT EXISTS ... AS SELECT` (the install guard refuses a raw CREATE TABLE even behind a hasTable check), and a backup that does not hold the rows now fails the migration (it was a silent return, so the migration was recorded as done with the columns still there). The columns are kept either way.

## [1.1.0] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- Clean separation: the moments name no class of another feature. A gift on a moment is sent through the base port `FeedGifts` and its card (name, picture, price) read through `GiftCatalogue::findMany` (both bound by the gifts feature, Null without it); without the gifts feature a send is 404 and writes nothing. The coloured name, frame and VIP badge on the author card come from the user payload (`worn_pack`, `worn_vip`).
- Removed: `moment_user_gifts.gift_id` foreign key on `gifts` (migration `2026_10_21_100100`; a fresh install no longer needs the gifts table), the dead columns `moment.comment_num` / `moment.like_num` (migration `2026_10_21_100000`, rows with a value are copied to `moment_dead_columns_backup_20261021` first), the routes with an empty body (`GET|PUT|PATCH|DELETE moment/{id}/gift`, `PUT|PATCH moment/{id}/comment/{c}`, `PUT|PATCH|DELETE moment/{id}/like/{l}`) and the two the app never calls (`GET moment/{id}`, `GET moments/{id}/gifts`) with their service and repository methods, unused imports, the unused `Moment::scopeWithUser` and `MomentLikes` self relations, the chat eager-load and the `chat_id` / `unread_messages_count` fields (the app never read them), two empty or dev-only seeders and one empty migration.
- Fixed: the feed's `orderByRaw` binds the user id instead of writing it into the SQL. (`GET moments/{id}/gifts` also used `CAST(... AS INT)`, which MySQL 8 rejects: it went with the route.)

## [1.0.2] - 2026-10-21
- Names the classes it uses by their new place (the agencies, inventory and rooms classes moved out of `app/`; the old names still resolve through an alias, but a type-hint, a `use` or a `::class` is read as written). Behaviour is unchanged.

## [1.0.1] - 2026-10-20
- Reads the bag through the bag's port (`UserPayload`/`BagItems`) instead of the user's pack relations; no behaviour change.

## [1.0.0] - 2026-10-20
- أول إصدار كميزة منفصلة: `feature.json` موقّع (`moments`)، السويتش `app_features.moments` (كان `moment`؛ الميجريشن بتنسخ الحالة)، صفحات اللوحة والمنيو والصلاحيات بتتزرع وبتتشال بأمر واحد.
- السيرفر بقى بيسأل الميزة بدل ما يقرا جداولها: `moments.user_statistic` و`moments.user_views` عبر `FeatureCalls`؛ علاقات `Gift::moments` و`GiftLog::moment` اتنقلت للـprovider.
- الإشعارات: `CustomNotification::momentComment/likeMoment/sendMomentGift` بقت `Services/MomentNotifier` (نفس النصوص والأنواع).
- اتنقل للموديول: `UploadMomentImageJob`, `MomentGiftResource`, `DeleteOrphanedMomentGalleriesSeeder`, صفحات `settings` و`gallery` و`admin/moments`، وحفظ رقم رفع اللحظة (`moment-config`) من `Modules/Public`.
- اتشال: `MomentsRepository`, `MomentSeeder`, `MomentFactory`, 11 ملف توثيق قديم, `run-seeder.sh`.
- **تنبيه نشر:** جوبات `App\Jobs\UploadMomentImageJob` اللي في الكيو وقت النشر هتفشل لأن الكلاس اتنقل؛ انشر والكيو فاضي.
