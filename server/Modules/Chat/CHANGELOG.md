# Changelog: chat

## [1.21.52] - 2026-11-27
- Arabic text for the `WhatsApp` key of the app texts (the app coverage guard found it equal to the English text). No behaviour change.

## [1.21.51] - 2026-11-26
- Docs only, no behaviour change. FEATURE.md: 20 routes (pin, clear), the developer section is titled `## للمطورين`; the listing no longer promises the block and "who can message me" (they are the Profile's), and says edit, pin, clear and link previews.

## [1.21.50] - 2026-11-25
- No comment outside the ports in the chat files (the guard `ChatFilesCarryNoCommentNoiseTest` was red on the merged tree): comments removed from the batch service, the message service, the provider and the room member entity. No behaviour change.
- `StrangerMessageCap::exemptWhen`, `exempt` and `clearExemptions` are removed (nobody registered an exemption): only friendship lifts a stranger's message cap, as decided on 11-01.

## [1.21.49] - 2026-11-23
- #380: the batch update of message receipts keeps the exception out of its result (the class only) and logs it; a deadlock is recognised by the driver code 1213, not by a look into the message.

## [1.21.48] - 2026-11-21
- The chat gives the word filter no field (owner 11-21: a chat is between people, nothing in it is forbidden): messages, edits, room invites and reports are no longer checked for forbidden words.

## [1.21.47] - 2026-11-17
- An album refused for a picture over the size limit also removes the pictures already stored for it (they stayed behind as orphan files).

## [1.21.46] - 2026-11-17
- A picture over the size limit is refused with a 422 naming the size (it was skipped without a word).

## [1.21.45] - 2026-11-16
- A message typed `gif` (or `img`) is checked as a picture, not as audio: a gif file is sent by anyone, no VIP (also a pre-uploaded one: it was stored as a voice message). A card is written in one transaction with the sender cursor, and the card and message senders share `ChatRoomMember::advanceReadCursor`.

## [1.21.41] - 2026-11-16
- A card sent as a reply (status reply, moment reply, gift, share) moves the sender's read cursor, so what I send never counts as unread on my side (`ChatRoomMember::advanceReadCursor`).

## [1.21.40] - 2026-11-16
- A test that an old server row named "Browse chat stats" reads in Arabic after `feature:upgrade --apply` (skipped until the base refreshes the name of a planted permission on upgrade). No code change.

## [1.21.39] - 2026-11-16
- The two panel permissions (`chat.browse-statistics`, `chat.browse-conversations`) carry a translated name (`chat::feature.permissions.*`, English and Arabic, and the Arabic text in `ar.json` for the role screen). No behaviour change.

## [1.21.38] - 2026-11-13
- The two VIP privilege slots now carry a translation key (`chat::feature.privilege_*`, English and Arabic files) as their one `name` and one `title`, the shape the VIP list reads: no per-language text in the registration.

## [1.21.37] - 2026-11-13
- The two VIP privileges this add-on registers (hidden last seen, hidden read receipts) carry ONE name and ONE title, in the panel's default language: the `name_en` / `title_en` copies are gone; the other languages come from the translation page. The VIP list reads the same registration.

## [1.21.36] - 2026-11-12
- Removed the one comment in `ChatPeerName` (ChatFilesCarryNoCommentNoiseTest). No behaviour change.

## [1.21.35] - 2026-11-12
- Removed `The file could not be read` from the chat translations: the base defines it (BaseKeysHaveOneDefinerTest). No behaviour change.

## [1.21.34] - 2026-11-12
- The inbox card service names its conversation `$conversation` instead of `$room` (the open features may not name rooms: the count of the chat goes back under its ceiling). No behaviour change.

## [1.21.33] - 2026-11-11
- Signed again on the app commit whose card test names a moment instead of a room; no module change.

## [1.21.32] - 2026-11-11
- Signed again on the app commit that tests the shared item card in the one-to-one bubble; no module change.

## [1.21.31] - 2026-11-11
- FEATURE.md also documents the `chat.shared_item` card the one-to-one chat draws for an old share wire (the app change); no server code change.

## [1.21.30] - 2026-11-11
- FEATURE.md documents how a feature sends a card of its own registered type through `sendCard` (the reel card), with the content-type number registry; no code change.

## [1.21.27] - 2026-11-11
- FEATURE.md describes `updateCard` as it behaves since 1.21.26 (publishes `message` to both sides after the commit); the update no longer builds the room resource it never used; the test proves nothing is published before the commit.

## [1.21.26] - 2026-11-11
- `ChatInbox::updateCard` (a card payload changed, e.g. a CP request accepted or refused) now publishes the same `message` event on the conversation channel after it saves, so the sender sees the change live; no new route, no schema change.

## [1.21.25] - 2026-11-10
- Texts only: the app text key `User #{number}` is removed from the Arabic app texts (a person with no name is `user #N`, English in every language by the owner decision). No behaviour change

## [1.21.24] - 2026-11-10
- A person with no name is `user #N` (the base `UserName`, English in every language by the owner's decision) on the conversation card as on the sender of a message; the translated copy (`unnamed_user`) is removed.

## [1.21.23] - 2026-11-10
- `GET api/chat/link-preview` is refused with 403 while the chat switch is closed, like every other chat route (it was missing from the routes the chat registers with the feature guard).

## [1.21.22] - 2026-11-10
- Texts for the two panel words that were given their own keys (`Chat reports`, `Day period`) in the English file; the text-parity test reads the base words too.

## [1.21.21] - 2026-11-10
- Three app texts that nothing in the app reads are removed from the Arabic file (`Deleted account`, `i'm having fun in this room`, `System Notifications`).

## [1.21.20] - 2026-11-10
- Arabic for `Cancel selection`, the name of the back button of the selection bar of the chats list.

## [1.21.19] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with another text: the base text is the one shown now (cleanup K-1110); this feature drops its copy of Unauthorized, user not found, Guest, Week, Month, permission denied, success, Message, User, Image, Saved Successfully. The panel and the API read the same texts from the base. No behaviour change

## [1.21.18] - 2026-11-10
- The unused panel text `Read` is removed (nothing in the chat reads it).

## [1.21.17] - 2026-11-10
- Three texts of the panel (`Read`, `Reports`, `Day`) carry their own keys (`Read action`, `Chat reports`, `Day period`) instead of the base keys of another meaning; the texts are the same.

## [1.21.16] - 2026-11-10
- Texts only: the keys the base defines in resources/lang and this feature carried again with the very same text (cleanup J-1110); this feature drops its legacy copies, identical to the base text, of Chat, Deleted user, Forbidden, Type, File, Messages, vs yesterday, View all, Saved Successfully, Search, Reset, Id, All, Reason, Details, settings, Fraud, Other, ID, Unauthorized, Read, Guest, Reports, Day, Week, Month, permission denied, success, Message, User. The panel and the API read the same texts from the base. No behaviour change

## [1.21.15] - 2026-11-10
- The pin code and its tests say conversation and chat where they said room (`chatOf`, `chatOfMember`, `$conversation`); no behaviour change.

## [1.21.14] - 2026-11-10
- `POST Chat-room/{id}/pin` pins a group or a channel for a member who is active or muted in it (same limit and order as a one-to-one chat); a creator who left or was banned, and anyone outside, gets 403. A one-to-one chat is pinned as before.

## [1.21.13] - 2026-11-10
- Texts only: the keys that several features carried with the same text (and the same spelling mistakes) are defined once, right, in the base (resources/lang); this feature drops its copy of members. The panel and the API read the same texts from the base. No behaviour change

## [1.21.12] - 2026-11-08
- Panel: the statistics and the settings pages are titled `Chat Statistics` and `Chat Settings` (they were `Statistics` and `settings`), and the notice that the chat needs Pusher ends in a real button that opens the Pusher settings.

## [1.21.11] - 2026-11-08
- `ChatGiftPlace` and its test call the conversation a conversation (`$chatId`, `$conversation`), so the open features name no room.

## [1.21.10] - 2026-11-07
- The refusal to delete a payment card for everyone lives in `Support/ChatGiftPlace` (one query for the whole list, a neutral sentence), so the rest of the chat names no gift; the guard test allows the word in that one file only.

## [1.21.9] - 2026-11-07
- A one-to-one conversation is a place a gift can be sent at (`gift_place.chat`, `Support/ChatGiftPlace`). The place id is the conversation; only the other person of it, with the door open in both directions (no block, `dm.open`), is a receiver, and the gift shows in the conversation as a card message of type `gift` written in the payment's own transaction (a type no client can post). Without the gifts installed nothing registers it and the chat is unchanged.
- `POST delete-Chat-Message` (delete for everyone) refuses a message of type `gift` with 422 and touches nothing in the list: the card is the record of a payment both people hold. Delete for me is unchanged.

## [1.21.8] - 2026-11-07
- An old direct chat that has messages but an empty `last_message_at` (the column came later with no backfill) stays in the list: a direct chat is hidden only when it has no date and no message at all. A deleted peer no longer sends the avatar or the id (`avatar` and `peer_user_id` are null).

## [1.21.7] - 2026-11-07
- The conversations list no longer lists a direct chat nobody has written in (it can exist so the first message has a place to go; the row shows after the first message). A person with no name is `User #<number>` and a deleted account is `Deleted account`, both translated (they were the English text `user #<number>` in every language and a blank). The app strings `Deleted account` and `User #{number}` are in the Arabic file.

## [1.21.6] - 2026-11-06
- The column drop tries `ALGORITHM=INSTANT` and, only when the server says that algorithm is not supported (older MySQL), drops the columns the plain way. When the copy of the values does not match, it logs a warning and keeps the columns instead of stopping the migrate.

## [1.21.5] - 2026-11-06
- The two names of the column drop of 1.21.4 are neutral: the migration is `2026_11_20_000200_chat_messages_drop_two_dead_columns` and its copy table is `f_chat__messages_dead_cols_backup_20261106`. Nothing else changes.

## [1.21.4] - 2026-11-06
- `chat_messages.room_id` and `room_owner_id` (dead since the chat reads `chat_room_id`) are dropped by `2026_11_20_000200_chat_drop_the_dead_voice_room_columns`: any value is copied first into `f_chat__messages_roomcols_backup_20261106` and counted back, an index or key on them goes first, and the drop is `ALGORITHM=INSTANT`. It is a no-op when the columns are already gone.

## [1.21.3] - 2026-11-06
- The hide-last-seen privilege no longer carries the unread `switch` key in its VIP registration; the user toggle still goes through `vip.privilege_has`.

## [1.21.2] - 2026-11-06
- The Arabic texts of the chat are plain standard Arabic (the app strings and the server texts), and a test fails when plain slang words come back.

## [1.21.1] - 2026-11-06
- The provider carries no comment outside the ports again (the comment of 1.20.3 made the no-comment guard fail).

## [1.21.0] - 2026-11-06
- The two VIP privileges (hide last seen 20, hide read receipts 29) are registered with `user_switch` and the chat believes only `FeatureCalls::call('vip.privilege_has', false, $user, <kind>)` (owner + switch open): no `payload` key of its own any more (the base `hide_last_active` presence key is now answered by the chat from that same call), so a closed switch shows the read ticks and the last seen. Tests: the answer is the reader's kind 29, a closed switch is read in the open, kind 20 drives the base presence.

## [1.20.4] - 2026-11-06
- The chat names no voice room: the test of the separation no longer imports the rooms feature, the send-path test table has no `now_room_uid` column, the listing and the notes no longer speak of inviting to a room, and the unused texts `Invite room` are gone. A guard (`ChatKnowsNoVoiceRoomTest`) keeps it so. A conversation is still called a room inside the chat (`chat_rooms`, `chat_room_id`, `/sync/rooms`). Code, texts and tests only.

## [1.20.3] - 2026-11-06
- Fix: the two VIP privilege names (hide last seen, hide read receipts) were translated while the provider booted, before the app provider added the other features' JSON folders. The translator keeps the JSON it loaded first, so every key of another feature's JSON (for example `country_admin.in_use`) came out as the raw key on every screen while the chat was installed. They are registered once every provider has booted. Code only.

## [1.20.2] - 2026-11-05
- Tests only: `ChatPrivacy::statusFor` is covered case by case, and a chat test now runs the real VIP chain (`ChatRealVipPrivilegesTest`, skipped unless the mall and the vip are installed). `PaidPrivilegeDeliveryTest` is removed: it tested the mall and vip packs, was skipped with the chat alone and failed against the present vip. The app side: `sendTyping` swallows a lost signal, tests for `from_seq`, the typing channel on close and the exempt key of the stranger cap.

## [1.20.1] - 2026-11-05
- The app side of the feature draws its own 3D icon (app kit); no server behaviour change.

## [1.20.0] - 2026-11-05
- The chat names no feature that is not its own. Removed: `ChatInbox::sendRoomInvite`, the feature call `chat.send_room_invite`, the message type `invite_room` with its fields (`room_owner_id`, `voice_room_id`, and the `room_owner_id`/`room_id` pair of the message payloads), the `in_room` field of a conversation row, and the texts "I invite you to enter my room" and `in_room`. The columns of `chat_messages` stay (old rows keep their data); nothing reads them. A feature that wants an invitation in a conversation sends a card of its own type with `chat.send_card` and draws it through its own renderer.
- The friendship rule for strangers no longer asks `agency.owns_agency`: a feature that lets some people be written to registers `StrangerMessageCap::exemptWhen(fn (int $recipientId): bool)` from its provider. `agencies` leaves the `optional` list.
- Guard `ChatNamesNoClosedFeatureTest`: the chat, groups, channels, status and customer service files name no voice room, live, gift, agency, family, game or CP (the two exceptions are written in the test with their reason).

- The owner's correction of the privileges: they are for the private chat only. Whoever hides that he is online is not seen online or typing, and he still sees the other online (the watchlist) and typing: the typing now travels on a new private channel of the pair, `chat.typing.{pair}`, that announces nobody (the presence channel stays refused to him; his app sends nothing on the typing channel). The chat also decorates `online_time` of a holder as empty (`UserExtensions`, owner `chat`). `ChatPrivacy::readSeqFor` is gone (groups and channels are not touched by the privileges).

## [1.19.0] - 2026-11-05
- The chat registers two privileges a VIP level can carry (panel slot `vip.privileges`, mode `switch`, no product): hidden last seen (kind 20, payload key `hide_last_active`, the key the base already honours in `UserDataHelper::presence`) and hidden read receipts (kind 29, payload key `hide_read_receipts`). Nothing in the chat names the VIP: who holds a privilege is asked by payload key (`Support/ChatPrivacy.php`); a server where no feature answers the key hides nobody and the chat works as before.
- Hidden last seen: the holder is left out of the other side's Pusher watchlist (`ChatServiceProvider`, `ChatPrivacy::visibleToWatchlist`), so Pusher never tells a contact that he came online, and he is refused the `presence-chat.dm.*` channel of a pair (`Routes/channels.php`), the channel that shows "online" and "typing" in an open conversation (his private message channel is untouched). `GET user-status/{id}` already answered offline for him (the base).
- Hidden read receipts: a message the holder reads is stored `status = seen` (his unread count goes to zero) with the new column `chat_messages.read_hidden = 1` (migration `2026_11_20_000100`); no `status_update` goes to the author, and the author is shown `received` (two grey ticks) for that message in every answer (`ChatMessageResource`, `ChatMessageV2Resource`, `SyncMessageResource`), for good: when the privilege ends the new reads show and the old ones stay as they were. A message sent while the holder has the conversation open (`MessageService`, `ChatCardService`) is marked the same way. In a group or a channel the "read by" list is the members' read positions: a holder's position is shown as 0 to the others (his own screen gets the real number); the position being one number, the day the privilege ends the messages he read meanwhile show as read.

## [1.18.4] - 2026-11-05
- "Your message was not sent: "{word}" is not allowed." (the word filter's toast, read from the chat, group and channel send paths) has its Arabic in the app bundle; a test holds it.

## [1.18.3] - 2026-11-05
- Merge of hana/chat-final-srv (c221099e3) into the final batch: that line's 1.18.2 (below, as it was) and the batch's own 1.18.2 (the `optional` of feature.json names `mall`, which that line's tree already did) carry the same number with different content, so the batch's comes in under this release; version = the higher plus a patch, re-sign pending.
- (the batch's 1.18.2) Fix: `optional` of feature.json names `mall` and not `inventory`: the line's tree brought the retired name back in the 1.18.1 merge (the two resources already ask `mall.has_in_pack`, so the declared optional feature has to be the one that answers).

## [1.18.2] - 2026-11-05
- The optional list names `mall` again: the merge of hana/chat-final-srv had put `inventory`, a feature that no longer exists, back.
- The edit of a message of the private chat has its own limiter `chat-edit` (30 a minute for one person), `Support/EditLimit.php`, so the link preview of the composer, joining a group and the reactions no longer use up the edits (and the edits no longer use them up): all had shared the one counter of `throttle:30,1`. The groups and the channels use the same limiter for their edits. The app does not stop a sender at the limit on messages to a stranger before it has read the app settings (the server decides and answers 429), a broken row of the outbox no longer hides the edits after it from the menu, and the unused imports are out.

## [1.18.1] - 2026-11-05
- Merge of hana/chat-final-srv (6ebfd98d6) into the final batch: that line's releases 1.15.0 to 1.18.0 (below, as they were) and the batch's own 1.14.1 (the merge of 56c4c9a64, two merge notes and no behaviour of their own) meet here. The line's tree has two shipped files the batch fixed and the line did not, so the folder is no longer the signed one: version = the line's highest plus a patch, re-sign pending.
- (the batch) Fix: `Http/Resources/ChatMessageResource.php` (`has_color_name`) and `Http/Resources/ChatRoomResource.php` (the colour-name check of the other user) asked `FeatureCalls::call('inventory.has_in_pack', ...)`, the retired inventory feature, where the bag was merged into mall; they ask `mall.has_in_pack` like the rest (no behaviour change where mall answers; with the retired name the call answered false). Tests: PaidPrivilegeDeliveryTest and ChatSeparationTest follow.
- (the batch's 1.14.1) Merge of hana/chat-final-srv (56c4c9a64): the batch's two merge notes, 1.11.1 (the message edit and the card on the encrypted channel with the store batch) and a 1.9.5 that carried the number of a release of that line, came in under that release; no behaviour change of their own.

## [1.18.0] - 2026-11-05
- `chat.dashboard_stats` is gone (the base never asked for it and no dashboard shows its figures), with `DashboardStats` and its test; a test holds that the call and the class stay out. The app drops the fields and parameters nobody reads (the video-send, fetch, send and recorder state, six local columns, `canTransfer`).

## [1.17.0] - 2026-11-05
- Dead reads and helpers of the chat go: `ChatInbox::sendToUsers` and the `NullChatInbox` nobody bound, the conversation id and the unread count a visited user page carried (two queries on every visit; the user lists keep theirs), the list of files of a deleted conversation and the page number of a reply (a count per reply). The docs stop naming `chat.constrain_users`, which no code registers.

## [1.16.0] - 2026-11-05
- The app is told the cap on messages to someone who is not a friend (`limit_chat_message` and `limit_chat_message_unlimited` in `/config/settings`), so the app stops the sender at the administrator's number and not at a number of its own. Six app texts nobody asks for are out of the bundle.

## [1.15.0] - 2026-11-04
- The edit of a message is told for the group too in FEATURE.md, and the chat's own tests hold three things no test held: the length of a text shared with `invite-room` (20000 letters and 65535 bytes), the minutes a room gets from `RoomKinds::editWindowOf` (the panel's for a private chat, the kind's for a shared room, none when the kind is gone) and the sentence of the app bundle test about the ID.
- The message no longer answers `local_id` (the app sends `client_key`). The `members` relation of `ChatRoom`, the count of distinct users of a room (service, repository, scope), the private `getPublishableViewPaths`, three routes of the route guard that went in 1.2.0, the twin of the `chats` relation and 27 unused imports of the five chat modules are out. Nothing read them.
- Texts: `api_responses.failed`, `missing_params` and `done`, `presence`, `group not found` and four texts of the app bundle that nothing asks are out, and the `CP relation` text of the app bundle with them; "Reactions are off in this room" has its Arabic (it was in the code with none).

## [1.14.0] - 2026-11-04
- Fix: the word ID stays English in the Arabic of the app texts of the chat ("No user has this ID"); each chat module has a test of its own over its language files (`ChatTextsKeepTheTechnicalTermsTest`).
- The files of the chat carry no comment outside the ports (`Contracts/`, `Support/MessageTypes.php`), and the guard `ChatFilesCarryNoCommentNoiseTest` reads Chat, ChatGroups, ChatChannels and ChatStories; the code tokens are the same as before.
- `RoomKind::fanOutReaction` is told the reaction goes out once, on the encrypted content channel of the room, never on the own channel of a member.
- The route manifest no longer names `GET|POST api/Chat-room` (gone in 48222d535, the app never called them) and records the delete route as `api/Chat-room/{id}`.
- Brought in from the audit branch, whose signed numbers (1.10.0, 1.9.5) this branch had already used for other work:
  - Removed: the "hide chat" switch of the panel, by the owner's decision. Nothing in the app read it (`show_chat` and `hide_chat` of the user payloads were sent and never used, in the current app and in the four release builds, which read `show_chat` into a model nothing looks at and default it to true). Gone with it: the switch on the user forms of the shared-users and agency-users screens (`HideChatFormField`, the slot `UserFormFields` entry `hide_chat`), `show_user.hide_chat`, `app_setting.show_chat` and `app_setting.group_ban` (nobody read it either; one ban query less on every `user-app-setting`), and the dead "Enable Chat" switch (`chat_status`: the `custom_settings.field` slot had no screen to draw it since the Custom Settings screen went, so it was never visible; the `enable_chat` key of the version answer, its default row and its use in the default-screen option, which is now always offered). Their texts are gone (`hide_chat`, `Enable Chat`, and `open` / `close`, which only this switch used). The column `user_settings.hide_chat` and the settings row `chat_status` are dropped by `2026_11_19_000100_remove_the_hide_chat_switch`, after copying the people whose chat was switched off (and the value of the setting) to `f_chat__hide_chat_backup`; `down` puts them back. A person whose chat the panel had switched off sees it again on every build (it never hid anything). The user forms of AgencyApp draw whatever the `UserFormFields` slot holds, so nothing is left there.
  - Fix: the product name stays English in the Arabic text of the app: the button of a phone number in a chat says "WhatsApp", not "واتساب" (`Resources/i18n/app/ar.json`).
  - Fix: a tap on the phone alert of a message opens the conversation. The alert named the kind of the message (`text`, `image`...) in its `message-type`, which names no conversation, so the app had nothing to open by. It now names the room: `chat-message` for the private chat (`Support/PushTypes.php`), and the groups and channels add-ons send `chat-group-message` and `chat-channel-message`. The kind of the message is no longer on the alert. A group or channel alert also carries the number of the group or channel (`group_id`, `channel_id`), because the app finds them by it and not by the number of the room; `room_kind` is gone (the type says it). Old app builds (releases fihoo 1.0.5, nuo 1.0.39, snapy 1.0.40, tego 1.0.45): nothing changes for them. A tap on a chat alert opened nothing with the kind and opens nothing with the new names (their switch ends in a branch that does nothing), and they hide an alert in front of the open conversation only for `chat-payload` and `send-notifaction`, which this server never sent, so it is shown then as before. Needs the app build that routes the new names (`chat_push_routes.dart`) and that reads the JSON of `message-type`, `data` and `user` (one token is sent with those three as JSON strings).

## [1.13.0] - 2026-11-04
- A message is limited by letters (20000) and by bytes (65535, the room of a text column: an emoji takes 4), whatever the kind of room, and the refusal is told in the language of the reader (`MessageLength`); it is asked on the send and on the edit of the private chat, and the groups and channels ask it too.

## [1.12.0] - 2026-11-04
- The phone is told how many minutes an edit may wait in the room it reads: `paginates.edit_window_minutes` of the messages sync is the panel's number for the kind of room (`RoomKind::editWindowMinutes`, `RoomKinds::editWindowOf`; 0 means no editing there), so the app hides "Edit" when the server would refuse and the writer does not lose the words. A kind of room that does not edit answers 0. The app's translations: `WhatsApp` stays in English, `CP` is `CP relation` (the relation card of the chat), the "all caught up" sentence is the one of the base; the two texts the app no longer has (`Message edited`) are gone. A test holds the order of the events of an edit with a link: `message-edited` goes out before `link-preview`.

## [1.11.0] - 2026-11-04
- The card of a link in a group or a channel no longer travels on the own channel of each member (`private-user.{id}` is not encrypted, so nothing a conversation linked to may). Like the words of an edit, it goes once on the encrypted channel of the room, and each member who reads the room (active or muted, as a message) gets on his own channel only `{id, chat_room_id, server_seq}` of the message that has its card now, which a phone outside the conversation reads again. For that `RoomKind` gains `contentChannel(room)` (the encrypted channel the content of a room of that kind travels on) and `RoomKinds::contentChannelOf(room)` answers it for any room, the one-to-one chat included (a room whose kind is gone has none and is told to nobody). An add-on that registers a kind must implement the new method (chat_groups 2.2.3 and chat_channels 1.2.9 do). The app reads the signal and the card from either place, so it needs no new build.

## [1.10.1] - 2026-11-04
- The new words of an edit and the card of a link no longer travel on the user channel (`private-user.{id}` is not encrypted, so no word of a conversation may). `message-edited` (the words, `edited_at`, the card) goes once on the encrypted channel of the pair, and each of the two user channels gets only `chat-updated` with `server_seq: null` (an edit takes no seq), which makes a phone that is not in the conversation catch the room up and read the edit from the sync (`edited_since`). The `link-preview` the job brings after the send rides the encrypted channel of the pair too; each user channel gets `{id, chat_room_id, server_seq}` of the message that has its card now, and the phone reads that message again. Requires the app build that does it. A group or a channel still tells the card of a link on the user channels of its members.

## [1.10.0] - 2026-11-04
- Editing a message of a private chat, like WhatsApp and like the channel post: the writer changes the words of a text message inside a window the panel sets, the other person's phone shows the new words and "Edited" at once, and a phone that was away gets it in the sync. The old route `PUT Chat-Message/{id}` is the one route (the first app keeps working: it still takes `message_id` and `message` in the body, and the id may now be in the address alone). It used to change the text without saying so and without telling anybody; now it writes `edited_at`, answers the message as the resource, and publishes `message-edited` (`message_id`, `server_room_id`, `message`, `edited_at`, `link_preview`) to the user channels of both people (the writer's other phones too). Only the writer, only a text message (not a photo, voice, video, shared card or system line), not one removed for everyone or by its writer, only in a one-to-one room (a message of a group or a channel is refused with 422: the channel has its own route and a group has none), not after a block, and in the window or it is 422 with a sentence; a person under a write ban gets the write refusal and the route is throttled at 30 a minute. An edit takes no `seq` (the room's numbering is untouched; a phone that was away asks by time with `edited_since`). The same words change nothing and tell nobody. A link in the new words follows the edit exactly like the channel's (the card comes later by the queued job; no link drops the card). New setting "Minutes a message can be edited" (Media tab, `feature.chat.edit_window_minutes`, 15 unless changed, 0 turns editing off, at most 1440). `Modules\Chat\Support\MessageEdit` is the one place for the rule (window, what counts as text, the row change, the event); the channel edit uses it too. Removed what the old edit left unused: `ChatMessage::canBeEdited` (a fixed 15 minutes), `ChatRepository::updateMessage` and the text "Deletion is permissible within 15 minutes after sending.". Requires the app build that shows "Edit" in the message menu.

## [1.9.6] - 2026-11-04
- The migration that fills `link_preview_image` of old cards reads the database and nothing else: it called a class of the module, and a migration is shipped alone, before the code that follows it. The rule that names a picture and the mark of a finished pass now live in the migration too, and a test holds them together with the ones the cleaner of pictures uses. App: three whole-line comments of the 1.9.5 fixes become docs; nothing changes on screen.

## [1.9.5] - 2026-11-04
- A link of the app itself (`/deeplink?data=group_...`, `/deeplink?data=channel_...`, any `/deeplink` page) never gets a link card: `LinkPreviews::firstUrl`, the composer endpoint and the job skip it, and `LinkPreviews::payload` does not send a card an older message kept for such a link. The apps draw a group or channel invitation as its own card; the card of the "download the app" page hid it. App: a link card paints its picture (it was built hidden) and drops the empty box when the picture cannot load; the invitation card shows again inside a group or channel conversation.

## [1.9.4] - 2026-11-04
- Build 11 merge of the message edit (1.8.7) and the link preview (1.9.3): both columns (`edited_at`, `link_preview`) and both fields of the message resource stand together. Editing a channel message follows its link preview like editing a private message does.

## [1.9.3] - 2026-11-03
- Second security review of the link preview. (1) `SensitiveUrl` judges names after making them plain (camelCase split, every separator one `_`: `authToken`, `auth-token`, `resetToken`, `sessionid`, `rlkey`, `apikey` are caught), reads matrix parameters (`;jsessionid=`) and a fragment (`#access_token=`), refuses a UUID anywhere (a path piece, a value), a long piece of letters and digits that is not words (20 or more, a digit and a letter, entropy of 3 bits or more per character: a token, a hash, a file key, whatever the case), the one or two letter names that carry an opaque value (`t`, `k`, `h`, `c`, `e`, `x`; a time such as `t=90` or `t=1h2m3s` is fine), and any piece that follows `login`, `signin`, `join`, `accept`, `claim`, `redeem`, `sso` (plural words too: `invitations`). `youtube.com/watch?v=<id>`, `youtu.be/<id>?t=43` and plain slugs are untouched. (2) `SafeFetcher::get(..., $refuseSecrets)`: the page fetch refuses every address of the chain, so a short link that redirects to a reset or login address is never opened (the picture fetch does not: a picture is not a one-time action and a CDN redirect to a signed address is normal). (3) Backfill of `link_preview_image`: migration `2026_11_18_000100` fills it from `link_preview` in chunks of ids for the cards written before the column existed (1.9.0 and 1.9.1 were never put on a server, the merge is safe anyway), and `PurgeLinkPreviewImages` runs the same pass until it is complete (the mark is in the cache) and sweeps nothing before that, so a live card with an empty column never loses its picture. Deploy requirement (FEATURE.md): the PHP environment needs `RES_OPTIONS="timeout:2 attempts:1"`.

## [1.9.2] - 2026-11-03
- Security review of the link preview. (1) A host with a dot at its end (`evil.com.`) is refused: the pinned lookup was keyed by `evil.com`, curl looked up `evil.com.` itself and a DNS that changes its answer could reach an internal address; and the transport now checks, on the first header, that the connection that answered is the address the guard checked (`CURLINFO_PRIMARY_IP`). `CurlTransport` has tests against a real local web: the pin for a name nobody resolves, the dotted name, a redirect that is reported and not followed, a proxy in the environment that is not used, the body cap, only http and https. (2) A picture is refused before it is decoded when it announces more than 4 million pixels (was 25 million: a 84 KB PNG of 5000x5000 killed the worker with an uncatchable fatal error) or when the decode does not fit in what is left of `memory_limit`. (3) The cleaner of card pictures asks "does a live message use this picture" by an indexed column (`chat_messages.link_preview_image`, migration `2026_11_17_000100`) instead of a `LIKE` over the messages, reads the folder one bucket at a time from where the last run stopped (a folder of any size is covered over the runs, nothing is held whole), counts a message deleted for both sides as gone, and a picture that a card uses again after a day is rewritten so that file age means "nobody asked for it". (4) Text cleaning removes control characters before `strip_tags` (`<` + form feed + `img` was glued into a live tag afterwards) and no angle bracket is left in a stored title or description. (5) The job reads the admin switch when it runs, and carries no address (it reads the first link from the message), so a failed job holds no link. A link that looks like it carries a secret (a query name such as token, key, code, sig, reset, verify, magic, session, a path piece such as reset or invite, or a long opaque mixed-case piece) is never opened and gets no card: a GET can spend a one-time token and its picture would be kept in a public folder; doubt means no card. The composer endpoint gets 2 seconds for the page and 1.2 for the picture, and a failure in that short time is not remembered. A name that mixes alphabets, or is wholly Cyrillic or Greek, is shown as punycode on the card.

## [1.9.1] - 2026-11-03
- The send never waits for a link's page. Before, the card was fetched inside the send (up to 4 seconds before the message was stored); now the send only reads the cache: a known card is written at once, an unknown address is left for a queued job (`UpdateMessageLinkPreview`, after the message is stored and broadcast) that fetches it, writes `chat_messages.link_preview` on the same row and publishes a `link-preview` event (`{id, chat_room_id, link_preview}`) to the user channels of the two people of a private chat, or of the active members of a group or channel (chunks of 100), so both sides show the card on the message they already have. The job leaves alone a message that was deleted (for everyone, or the row is gone) or edited to another address before or while it ran. An edit to a new address does the same (no old card on the new link; the job brings the new one). The composer endpoint answers `preview: null` instead of an error when the fetch blows up. The send answer carries `link_preview: null` when the card is not known yet; the app keeps the card of its composer and takes the event. Daily at 04:20 `PurgeLinkPreviewImages` removes the stored card pictures that no message points at (older than 2 days; a picture is named by the hash of its address, so the row JSON is searched for that name; 2000 files a run).

## [1.9.0] - 2026-11-03
- Link preview, like WhatsApp: a link in a text message of the private chat, a group or a channel gets a card (picture, title, domain) that the SERVER reads and keeps on the message row (`chat_messages.link_preview`, one JSON column, migration `2026_11_16_000100`), so the other side gets the same card in the send answer, the realtime and the sync, and an old message never makes a request. `GET chat/link-preview?url=` gives the composer the card of the link being typed (30 requests a minute); the send does not need it (it finds the first link itself and reuses the cached card). The client only says whether it wants a card (`no_link_preview`): a card sent by the client is ignored, never stored and never shown to anyone. A link with no data (blocked, dead, no title) is sent as plain text and a failure of any kind never stops the send. The fetch is a server-side request, so it is guarded: `http` and `https` only, ports 80 and 443, no user name in the address, a host that resolves to a private, loopback, link-local, metadata, multicast or reserved address (IPv4, IPv6 and the IPv4 inside a mapped, NAT64 or 6to4 IPv6) is refused after the DNS lookup and again after every redirect (at most 3), the connection is pinned to the address that was checked (a DNS answer that changes in between is not followed), 4 seconds for the whole fetch, 512 KB of HTML (cut, the head is enough) and HTML only, 20 network fetches a minute per person (a cached card is free), cached by address (6 hours, a failure 15 minutes). YouTube links are read through oEmbed. The picture is fetched through the same guard, checked to be a real picture (2 MB, 25 megapixels), and stored again as a small JPEG of our own under `chat/link-previews/`, so nobody loads a picture from the site the link points at; the text of the card is made plain words (tags, control and direction-forcing characters removed, lengths capped). An edited message keeps, moves or drops its card with its first link. New Chat setting "Link previews" (Media tab, `feature.chat.link_preview`, on by default; off: the server opens nothing). New strings (en, ar) for the setting.

## [1.8.7] - 2026-11-04
- The sync's `edits` no longer drop edits silently past 100: the answer says `paginates.edits_has_more` and gives `paginates.edits_cursor` (`edited_at` seconds and `id` of the last edit sent); the next call sends them as `edited_since` and `edited_after_id` and gets what comes after, ordered by edit time then id, so any number of edits that share a second arrive once each. Without `edited_after_id` the call reads `>=` the second, as before.

## [1.8.6] - 2026-11-03
- An edited message says so: `chat_messages.edited_at` (the column of the first offline-sync migration was dropped as dead in 1.4; migration `2026_11_17_000100` brings it back, with an index on room and edit time) is sent as `edited_at` in the message resource and the sync row (nothing for a message deleted for everyone). The sync of a room, in the `since_seq` mode, takes `edited_since` (seconds): it answers `edits`, the rows the caller already holds (at or below `since_seq`, after what it cleared) edited from that time on, at most 100, oldest first, and `paginates.server_time`, the time the server took before reading, which the app sends as the next `edited_since`. A call without `edited_since` is answered exactly as before plus an empty `edits`.

## [1.8.5] - 2026-11-03
- The migration that numbers the old rooms' messages and gives their two people member rows (`2026_11_02_100000`) stands on the database alone: it no longer runs the `BackfillChatSequenceAndMembers` command, so it cannot break on a server whose code is older than the migration. The same result, with one fix: the rooms are walked by id, so a database with more than 200 rooms that need numbers no longer skips the rooms the paging moved past. The command stays for a manual run.

## [1.8.4] - 2026-11-03
- Comments and supervisor file headers say "groups and channels" instead of "big rooms" (no code change).

## [1.8.3] - 2026-11-03
- `RoomFanOut` (Support): the queue of the big rooms (groups, channels) and the one-round-trip dispatch of their chunk jobs, so a big room never makes a private message wait. `CHAT_ROOMS_QUEUE` names that queue; when it is empty the rooms use the private chat's queue, whatever `REALTIME_QUEUE` names (`realtime` by default); the supervisor programs `rt-rooms-worker-1/2` listen on `realtime-rooms` and do nothing until the variable is set to it.

## [1.8.2] - 2026-11-03
- A room kind's `syncPayload` receives the caller's own membership of the room (the sync already read it), so a kind that answers differently to its managers does not ask the database once per listed room.

## [1.8.1] - 2026-11-03
- Forward, after the review: the send routes of the conversation, the group and the channel carry the named limiter `chat-forward` - 30 forwarded messages a minute per user by default (a forward copies the files, so it has its own limit; a plain message is not counted). The number is the Chat setting "Forwards per minute" (Media tab, 1 to 600), and the 429 (`code` `forward_limit`) is worded in the user's language. A forward copies only the chat's own files - a path under the chat media folder or an object uploaded through the chat; an old or imported row that points anywhere else is refused with 422. A forward that fails after its files were copied (in the push step) removes the copies together with the message row. New strings: 'You are forwarding too fast, try again in a minute', 'Forwarding', 'Forwards per minute' and the setting's hint (en, ar). New setting `feature.chat.forward_per_minute` (default 30).

## [1.8.0] - 2026-11-03
- Forward: `forward_of` on the one-to-one, group and channel send copies a message the sender can read (words, kind, duration) and marks it forwarded (`forwarded` in the sync and the send answers). Everything is checked before a row is written, so a refused forward leaves no message behind (a retry with the same `Idempotency-Key` is refused again, not answered with a message that was never sent), and a failure after the row is made removes it. The media switches are honoured per kind (picture, gif, video, audio, pdf) and so are the size limits. The stored files are copied into the new conversation's folder, so deleting the original conversation's media does not break the forwarded message. The group and channel send also remove an unsequenced row when the upload or the broadcast fails. The private message alert carries the sender's picture. New strings: 'This message cannot be forwarded' (en, ar).

## [1.7.2] - 2026-11-03
- The sync of a message that answers another carries the quoted message (`replay`, the shape the send answers with), so a reply keeps its quote in the private chat, the group and the channel. The app asks 'Type a message' in the one-to-one composer like the group and the channel, and the strings of the removed phone and ID lookups and of the chat's visitors icon (the profile draws the visitors) are gone from the Arabic file.

## [1.7.1] - 2026-11-03
- The migration that drops `chat_blocks` always fills `f_chat__blocks_deleted_backup` (create if missing, then insert ignore) and checks that every row is in it before the drop, so a run that was cut after the copy table was made cannot lose blocks. The chat no longer registers its own `dm.open` gate: the profile's gate is the one that shuts the door of a blocked pair. This release and the profile's block release (profile 2.5.x, `profile.blocked_ids`) go down together on a server: the profile's migration copies the old chat blocks first, then this one drops the table.

## [1.7.0] - 2026-11-03
- The chat keeps no block of its own: `chat_blocks`, `/black_list` (list, add, remove, check), `ChatBlockService` and `ChatBlock` are gone. Whether two people are blocked is asked of the profile (`profile.is_blocked`; with no profile nobody is blocked), the direct-message gate `dm.open` asks it too, and the `chat-unblocked` signal to both sides is now sent when the profile announces `social.unblocked`. A migration gives the profile the blocks made in the chat after its own copy, keeps the old table in `f_chat__blocks_deleted_backup`, then drops it (it does nothing, and `chat_blocks` stays, on a server with no `social_blocks`).

## [1.6.16] - 2026-11-03
- App only: the kit names no feature (the official-team label is a mini label, the conversation header takes a title mark, the recorder takes amplitudes); the server is untouched.

## [1.6.15] - 2026-11-03
- A voice recorded in the app is moved to the app folder before it waits for the network (app change; the server is untouched).

## [1.6.14] - 2026-11-03
- Report from a conversation: a member who has left or was banned from a group or channel is told the conversation is not found (404) and nothing is copied; before, his report copied the messages written after he left. A private conversation still needs the reporter to be one of the two. The copy reads at most 10 pages of the room, so a room whose messages are all deleted for the reporter ends at once. Tests for the sender name of a message deleted for all, of a removed user and of a message with no sender.

## [1.6.13] - 2026-11-03
- App words for the chats list: "Official team" (the badge beside the admin contact; the Arabic is الفريق الرسمي), and the dead "Groups and channels" is gone (groups and channels are tabs of their own now). The block after a report goes to the profile's one block; the chat keeps no block of its own in the app.

## [1.6.12] - 2026-11-03
- The sync payloads (`GET /chat/sync/rooms` last message, `GET /chat/sync/rooms/{id}/messages`) carry `sender_name` so a group row can show who wrote the last message. Arabic for the new header and recording-panel words (Reply, Close, Resume).

## [1.6.11] - 2026-11-03
- Report from a conversation: the reporter must be in that conversation (a disabled check let an outsider copy it), and the copy holds five visible messages even when the newest ones are hidden from the reporter. The unused minutes-ago translation is gone (the chat shows one clock face); Arabic for the report window.

## [1.6.10] - 2026-11-03
- Report and block from inside the conversation, like WhatsApp. `POST /chat/report` takes an optional `chat_room_id` (target `user` or `message`): the reporter must be in that conversation and so must the reported person; then the server copies the last 5 messages the reporter can see (not deleted for the reporter, after the point he cleared) into `f_chat__report_messages` (new table: the text, type, file name and time, no key to the message, so the report stays readable if the messages go). The copy is never taken from the request. With `chat_room_id` the `reason` is not needed (`chat_reports.reason` is a nullable string now, `chat_reports.chat_room_id` is new; migration 2026_11_14_000200, listed with the data migrations the installer does not scan again); without it nothing changed: `reason` stays required and from the same list. The reported person gets nothing: no notification, no field in any API. The page `/admin/chat-reports` shows the five messages of a report (same permission). The block is the existing `black_list/add`; the app calls both and says which one failed.

## [1.6.9] - 2026-11-03
- Fix for 1.6.8: the migration that drops `chat_rooms.user_1_deleted` / `user_2_deleted` no longer asks whether `hidden_at` is set (it is emptied on purpose when a conversation is opened again, so a customer who deleted a chat and then talked again would have been stopped). A room counts as moved when the move (2026_11_12_000100) recorded its value: a row for it in `f_chat__rooms_deleted_backup` equal to the column. A value with no equal copy stops the migration with the room ids and a step to take, and nothing is changed. A room with no `user_id` (or `user_id2`) has no member to move its value to: the move only copied it to the backup table, so that value goes with the table (it names nobody).

## [1.6.8] - 2026-11-03
- `chat_rooms.user_1_deleted` and `chat_rooms.user_2_deleted` are dropped, with the copy table `f_chat__rooms_deleted_backup` (migration 2026_11_14_000100, listed with the data migrations the installer does not scan again). The "deleted for me" of a conversation was already `chat_room_members.hidden_at` since 1.6.x, nothing read the two columns. The migration drops nothing unless every room that still has a value in them has it on the right member (`hidden_at` set); otherwise it stops with the room ids and changes nothing. Running it again is harmless; `down()` adds the columns back and fills them from `hidden_at` (the backup table is not recreated). The columns of the same name on `chat_messages` are another thing and stay.

## [1.6.7] - 2026-11-03
- A link to a stored file counts as ours only when its host is the storage host or `app.url` (the request's Host header is no longer trusted). What is stored in the message is the registered upload name, never the text the app sent (no `?v=2`, no other letter case). A `file` that is a list of texts or a map on a 1:1 message is a 422 like in groups; a single uploaded `file` works on 1:1 messages.

## [1.6.6] - 2026-11-03
- A message may name a stored file (`file`, `video_name`) only when its sender asked `/chatVideo` for that very upload link: the link is recorded in `f_chat__uploads` (new table). A file of somebody else, a path nobody uploaded through the chat, a link to another host, and a file whose extension does not fit the message type (voice: mp3 wav m4a aac ogg; image: jpg jpeg png gif webp; video: mp4 mov m4v webm) are a 422. Messages already sent are untouched. A file uploaded before this update and not yet sent is refused once: the app resends it by asking for a new link.

## [1.6.5] - 2026-11-03
- A message sent with one uploaded `file` (not a list) no longer fails with a 500 in the media check: the check reads the upload whether it came as one file or as `file[]` (`UploadedFiles::list`). `UploadedFiles::rule()` makes anything else than a stored reference, a file or a list of files a 422.

## [1.6.4] - 2026-11-03
- A chat of the chat's own type with nobody else (a message to yourself) is a conversation for the registry too: `memberMaySeeRoom` asks `isDirect` like every other door, so a reaction in it is not refused.

## [1.6.3] - 2026-11-03
- Merged the base 1.5.22 line (pinning, cleared_seq, hidden_at, play/pause texts) into the add-on-aware chat: the sync room carries pinned_at, cleared_seq and the kind block together.

## [1.6.2] - 2026-11-03
- The tab of groups and channels in the chat is named after what is installed (Groups, Channels, or Groups and channels): Arabic for `Channels` and `Groups and channels`.
- A room of the chat's own types (`friends`, `guest`) stays a conversation between two even when its second person is missing (rooms of those types without `user_id2` were hidden by 1.6.1); `RoomKinds::isDirect` and the sync filter say so.
- The listing names the two add-ons (Groups, Channels) in all 12 languages; `FEATURE.md` describes the `RoomKind` door instead of the old `GroupRooms` port.

## [1.6.1] - 2026-11-03
- A one-to-one room is the room with a second person (`user_id2`); its `type` (friends, guest...) is not a kind. Only a room without a second person goes to the kind registered for its type.

## [1.6.0] - 2026-11-03
- The chat no longer knows the name of a kind of shared room. An add-on that owns a room `type` registers one `RoomKind` (`Modules\Chat\Support\RoomKinds::add`) and answers for its rooms only: who may post, how a message and a reaction reach the members, whether the room is alive, what a report on it points to, and its block in the sync answer (keyed by the kind's relation name). A room whose type has no registered kind is closed (not listed, not readable, not postable). `GroupRooms` and `NoGroupRooms` are gone.
- A report can point at the entity of any registered kind: `chat_reports.target_type` is a string (migration `2026_11_03_100000`, `down` puts the enum back) and the allowed targets are the chat's own plus the ones the add-ons register (`ChatReport::targetTypes()`).
- The sync answer carries `type` = the room type (`dm` for a one-to-one room) and the kind's block under its relation name.

## [1.5.22] - 2026-11-03
- The deleted-for-me migration changes a member only once: a member already hidden is skipped, so running it again never moves the cut and no message that came after the deletion disappears.

## [1.5.21] - 2026-11-03
- The deleted-for-me migration only adds: it copies the old values of chat_rooms.user_1_deleted / user_2_deleted to the members (and to f_chat__rooms_deleted_backup) and leaves the two columns in place, so it needs no exemption from the installer; dropping them is a later release, after the code stopped reading them, with the owner's permission.

## [1.5.20] - 2026-11-03
- The deleted-for-me migration is listed with the data migrations the installer does not scan again (it copies the old values to f_chat__rooms_deleted_backup before it drops the two room columns, and down() puts them back); the install is tested on an empty server and over a room one side had deleted.

## [1.5.19] - 2026-11-03
- The deleted-for-me migration names its backup table literally (the install validator reads it) and cuts the old history for the member who deleted: cleared_seq and last_read_seq go to the room's last_seq, so old messages do not come back when the other side writes.

## [1.5.18] - 2026-11-03
- The app: the one-to-one write box is the kit's composer bar (empty field: microphone, camera and attach; words typed: the microphone becomes send and the camera hides) and keeps the hold, slide-to-cancel and slide-up-to-lock microphone; the reaction chips under a message are the same pictures the picker shows, with your own highlighted. Arabic for the attach, camera, send and voice-message button names.
- A reaction needs a seat: only the two people of a conversation, or a readable member of a group room, can react to one of its messages (anyone signed in could react to any message id).
- A reaction in a group room reaches every readable member live (it went to nobody), through the new port call GroupRooms::fanOutReaction.

## [1.5.17] - 2026-11-03
- One chat room per pair: the merge of doubled rooms is a safe migration (backup tables, one numbering pass ordered by time, reversible), and the texts for a message not found, copy and the WhatsApp-style links are in Arabic.
- "Deleted for me" of a conversation is one place: chat_room_members.hidden_at (the room shows again when a newer message arrives, the rule the room list always had); the content is cut with cleared_seq, and the loop that marked every message one by one is gone. A migration moves chat_rooms.user_1_deleted / user_2_deleted into the members with a backup table (f_chat__rooms_deleted_backup) and down() puts them back.
- The rooms sync counts the rooms on the first page only (the app keeps that total for its progress).
- Arabic for the play and pause buttons of a voice note.

## [1.5.16] - 2026-11-03
- Code only: the comments left in a migration and in ChatMediaLimits are gone (the chat ships without commentary).

## [1.5.15] - 2026-11-03
- Friendship is a request and an accept, not a follow: the chat listens to social.friended and social.unfriended (a plain follow no longer marks a conversation friends; an unfriend puts it back to guest so the stranger cap applies again), a new conversation is friends only when social.is_friend says so, and the share-to-all count is the live friends count.
- New command chat:reclassify-friends [--apply] puts back to guest the old friends conversations of people who are not friends (dry run by default, batches, safe to repeat; stops with the reason when the profile is not installed).

## [1.5.14] - 2026-11-02
- The count tag of a chat tab sits beside the word through the kit's own tab bar (the spacing workaround in the chat is gone).

## [1.5.13] - 2026-11-02
- The Arabic name of the chat tab is the same as the app's pack: «دردشة».
- The app: the tabs (all, unread) and the list share the search field's margin and the unread count sits beside the tab word instead of on it; the visitors are an icon in the chats title bar again, beside the menu, with the unseen count, and it opens the same visitors screen (it shows only when the profile is installed).

## [1.5.12] - 2026-11-02
- The app reads the times the server already put on the device clock (the `tz` header) as they are: the notifications-list stamp of the admin contact and the chat list is no longer shifted by the device offset, and a written label (a weekday, a date) is left alone.

## [1.5.11] - 2026-11-02
- The rows of chat messages that were written to the notifications list (the bell) are removed, with a copy kept in `official_messages_chat_message_backup_20261102`; a chat message is a phone alert only.

## [1.5.9] - 2026-11-02
- The chat tab shows an error with a "Try again" button when the app settings could not be fetched, instead of loading forever; the button asks for the settings again.

## [1.5.8] - 2026-11-02
- The chat tab waits for the server's realtime answer (loading, then the chat or the unavailable page) instead of fixing the page when it is first built. The unavailable page now says "We are working on it. Please try again later." (the old text told the user about a server setup).

## [1.5.7] - 2026-11-02
- Comments in the chat's PHP files are gone (the guard allows none outside the ports); two tests added: the unread list leaves out what the receiver deleted for himself, and a react on a message the reactor deleted for himself blanks his own answer but the Pusher payload for the other side keeps the message.

## [1.5.6] - 2026-11-02
- The sync (`/v1/rooms/{id}/messages`, and the last message of `/v1/sync/rooms`) sends a message deleted for everyone, or deleted by the one asking, as a mark only (the deleted flags, no words, no files, no reactions); a message the other side deleted for himself stays. A conversation a user deleted stays out of `/v1/sync/rooms` until a newer message arrives, as it already did in `/Chat-room`.
- A video is sent even when its frame cannot be cut: the frame is cut with the ffmpeg binary itself (no extra Composer package) and a failure leaves the video without a picture instead of a 500. The `pbmedia/laravel-ffmpeg` requirement is gone.
- The broadcast of a message goes through the base's realtime fan-out route (`dispatchRealtimeFanOut`: the `realtime` queue and its own workers) instead of an after-response closure, which under Octane piled up on the long-lived app and published every earlier message again with each later request.
- One rule of what a deleted message shows (`Support/DeletedMessages`), used by the sync and by `/Chat-room` (open and list), the unread list, the card's last message, the reply preview, the send/react answers and the Pusher react payload: a message gone for the reader (deleted for everyone, or by him) has no words, no files, no reactions and no reply text; the card skips a message the reader deleted for himself.
- A queue that is down when a message is sent no longer turns the send into a 500: the message is saved, the publish failure is logged as a warning, and the sync and Firebase carry it.
- `invite-room` answers 422, not 500, when `users` or `except_ids` is not a comma-separated list of ids.
- A send is refused (403) when any feature's `dm.open` gate denies it, so a block made from a profile stops the conversation too.

## [1.5.4] - 2026-11-02
- The unread count in the delete signal (`card-delete-message`) is the receiver's view: the deleter's messages the receiver has not read; it used to be counted from the deleter's side, which is always zero.

## [1.5.3] - 2026-11-02
- The delete signal on the unencrypted user channel (`card-delete-message`) carries only the room, its last sequence and the unread count, like `chat-updated`; it used to carry the whole room with its last message (text, albums, replies). The app refreshes the list from it by REST.

## [1.5.2] - 2026-11-02
- When Pusher refuses the publish (over its limit, any API error) a react, a delete and a share to many people no longer fail with a 500 or lose the share: the row is saved and sequenced, the REST sync and Firebase carry it. The chat lists its two Pusher settings (Enable client events, Enable watchlist events) in the Pusher tab of the panel, and its listing and docs give the Pusher steps.

## [1.5.1] - 2026-11-02
- Installing the chat over a server that already has conversations (no `chat_room_members`, no `server_seq`) now gives every old conversation its two members and numbers its old messages in the same install; before, they stayed out of the sync until someone ran `chat:backfill-sequence-members` by hand.
- The chat names no other feature's card: a feature that sends a share card registers its kind in `chat.message_types` with a `share` wire (`prefix`, `end`, `label`), the chat writes the card's preview in pushes and lists from that, and announces a sent card with the event `SharedToChats` (kind, target id, number of recipients, sharer) instead of `ReelShared`. A card nobody registered is plain text. The two sentences of the old cards leave the chat's texts. The Arabic texts keep ID in English.
- The world chat add-on is deleted (owner 2026-11-02; the groups take its place): the install of the chat removes its leftovers from an old server (the World Chat menu leaf, its five group-chat permissions and their grants, the `chat_world` switch and panel records), copying them to `*_world_chat_backup_20261102` tables first. The `group_chat` table and its messages are not dropped. Lifting a block now tells both sides on their own channel (`chat-unblocked`) so the app takes the pair channels again by itself.

## [1.5.0] - 2026-11-02
- The chat leans on the base's Pusher: `requires_services: ["pusher"]`, the gate asks `ExternalServices::available('pusher')`, and the sign-in watchlist gets the people the user has a private conversation with. Merged with the message-requests removal, the media work and the certificate pass (no comments in the files, sentences in both languages, a 422 for a kind nobody registered, self-room refused). Listing in 12 languages carries the Pusher warning.

## [1.4.0] - 2026-11-02
- Realtime on Pusher Channels the official way: one encrypted channel and one presence channel per conversation, a `chat-updated` signal on the user channel (no text), one batch trigger per message. Needs Pusher: without its keys the chat answers 503 `chat_needs_pusher`.

## [1.3.101] - 2026-11-02
- Message requests are gone (owner 2026-11-02): the route `guest-chat`, its controller method and service, and the two app texts leave; a chat from someone who is not a friend is listed with the others. The cap on messages to a non-friend is a setting in the chat settings: a number (1, 10, ...) or No limit; the other side answering does not lift it, only friendship does (read from the profile, `social.is_friend`); at the cap the send is refused with `friendship_required`. New config key `max_message_unlimited`. No table or column changes.
- The chat now adds to the profile's people lists (following, followers, friends, friend search) the room with each person and its unread count (`chat_id`, `unread_messages_count`), through the `relations_list` / `friend_search` relations and the `relations_list_item` payload; only on the signed-in user's own list. The No limit box in the chat settings page no longer crashes it.

## [1.3.100] - 2026-11-02
- The files of the chat and its add-ons carry no comments (only the docblocks of the ports); two guard tests keep banned words out of them.
- The people-search «visitors» row of the conversations list is merged from the visitors work.

## [1.3.99] - 2026-11-02
- A send names only the chat's own kinds of message (words, picture, video, voice, file) or a kind a feature registered in the place `chat.message_types` (key and body rules); any other `type` is a 422 with a translated sentence.
- A send that breaks before its message earns a server_seq leaves no row behind (a row without a seq never reaches the sync).
- The files of a message leave the API in one shape: the path on the media disk.
- Person cells and the Read button of the panel screens come from the panel kit.
- The hard-coded reel/room sentences leave the app language file.
- Merged from the offline work: `/sync/rooms` reports `total_rooms` (a new device shows a real download progress), a message is a phone alert only and never a row of the notifications list, the push tag is per sender.

## [1.3.98] - 2026-11-02
- Certificate pass. A room with oneself, a message to oneself and an empty message are refused with a 422 and a translated sentence; deleting a conversation that is not there answers a real 404; the block check with an id that is not a number answers 404 (was 500); close-chat answers JSON. Every sentence of the panel and the API has an Arabic and an English value (new tests guard it). The chat log is built by the feature (no channel to name in config/logging.php) and the upload scopes of the chat are declared.

## [1.3.97] - 2026-11-02
- The search box of the conversations screen finds people through the base search (number or a part of the name, friend or not), next to the conversations and the messages that hold the word; it always ends in a list, no results or a retry. Server: a test of the request the app sends, one Arabic sentence for the failed search.

## [1.3.96] - 2026-11-02
- The Arabic name of the feature in the panel is «الدردشة» (was «الشات»), in the feature name, its description and the statistics card text. No server code changed.

## [1.3.95] - 2026-11-01
- Signed against the app commit where a 422 on a send shows the server sentence (the refusal of a switched-off kind, an oversize file, a forbidden word). No server code changed.

## [1.3.94] - 2026-11-01
- A send whose attachment the Media settings refuse (kind switched off, file over the size, stored file unreadable) is refused whole with a 422 and a translated sentence before any message row is written, for 1:1 and groups (MessageService::assertMediaAllowed).

## [1.3.93] - 2026-11-01
- Media limits also bind the two by-name send paths (a stored file named in `file`, and `video_name`): a kind switched off is refused, and the size limit reads the stored file. Conversations (panel): an admin limited to countries reads only the users of those countries (search, a person's list, a room; outside answers 404).

## [1.3.92] - 2026-11-01
- Chat Settings is one page of tabs (General, Media, Administration contact, and the tabs add-ons register in chat_settings.tab). Media: the kinds of file and the largest size of a file and of a video are settings (defaults as before: all five kinds, 10 MB, 200 MB) that the send path reads.

## [1.3.91] - 2026-11-01
- Panel: the Conversations permission is chat.browse-conversations (the first 1.3.90 build named it browse-chat-conversations). An existing server gets the permission and the menu row from feature:upgrade chat --apply.

## [1.3.90] - 2026-11-01
- Panel: a Conversations screen (chat-conversations, permission browse-chat-conversations for the admin position): find a person by name or ID, list their one-to-one conversations, read one (text, pictures, time, pages of older messages), read only. Server only.

## [1.3.89] - 2026-11-01
- Tests only: the chat menu section rename keeps the section's own order and icon, and a feature record under both titles ends as one.

## [1.3.88] - 2026-11-01
- The panel section is called "Chat" (it was "Chat & Groups"; the groups add-on puts its pages inside the same section when installed). A migration renames the stored section row and the features' records of it on a server that has it. Server only.

## [1.3.87] - 2026-11-01
- App: the label of a person with no name is the fixed text "user #<ID>", exactly the base's wording, English in every language (no translation key; the Arabic line of 1.3.86 is removed).

## [1.3.86] - 2026-11-01
- App: the label of a person with no name is the translatable key "User #{id}" (Arabic in the app translations) and carries the ID the screens draw. Tests: the room card and a message's sender are named by the fallback, a deleted sender gives no name and no error.

## [1.3.85] - 2026-11-01
- Fix: a person who set no name is listed as "user #<number>" (the base's own fallback, UserName) in the conversation list, the opened chat and a message's sender, instead of a blank. App: the same in the new-chat picker; a conversation first learned from the rooms list shows its last-message preview (the receiver saw a blank row where the sender saw "You: Photo").

## [1.3.84] - 2026-11-01
- Refactor, no change of behaviour: the reports screen is drawn from the panel kit (a data table with a filter toolbar, filters validated); the hide-chat switch texts and the report reasons are translated; the unused `byUserInRoom` scope and the `addons` key go; Arabic for "Chat Settings" corrected. Panel texts: one name "الدردشة" in Arabic, "Target ID"/"Reporter ID" capitals, "Deleted user" translated, the maximum-messages field has a hint saying it applies to chats with non-friends and that 0 means none can start. Tests: the contacts batches (at most 500 numbers each), the progress, the new-chat picker, and the reports filter by reported user. App: the contacts picker shows a percentage bar, sends the last 10 digits in batches of 500 and tells why it failed; the quick-view cards, the open-conversation call and the bubble corners are written once. New chat finds any user by exact name or UID (the friends first); the friend-request screen is the inbox of chats from non-friends and is called Message requests; the duplicate second floating button is gone and the remaining one has a tooltip.

## [1.3.83] - 2026-11-01
- Tests only: a test that the chat registers the `text.fields` slot with its four routes and fields (so a word filter reaches the chat), and the 404 of a missing room comes back.

## [1.3.82] - 2026-11-01
- Tests only: the chat tests are one test per behaviour (source scans, duplicates and migration/up-down checks removed; the send, sync and card tests are grouped in Send/, Sync/, Cards/ and build one scratch database per class); the chat app tests are 183 tests in 18 files.

## [1.3.81] - 2026-11-01
- A message's length (duration) is checked: digits, colons and a dot, up to the 20 the column holds (422 otherwise); the chat settings page, the contact form and the pre-uploaded media are tested.

## [1.3.80] - 2026-11-01
- Tests only: the tests of the groups, the world chat and the agencies moved to their own modules; the test harnesses open the chat switch on their scratch server.

## [1.3.79] - 2026-11-01
- A voice message sent as an already-uploaded file keeps its length for the receiver (it was dropped). The administration-contact form of the chat settings, its save route and its public config keys exist only while the customer service is installed. App: the groups tab shows only while the groups add-on is installed; the administration contact is read only with the customer service.

## [1.3.78] - 2026-11-01
- Code only: the follow, UID and country classes it names moved into the profile module (renamed namespaces, same behaviour).

## [1.3.77] - 2026-10-30
- Test for the three card calls (send, read, update through `FeatureCalls`).

## [1.3.76] - 2026-10-30
- Other features can send and read a card through the calls `chat.send_card`, `chat.card` and `chat.update_card` (plain values; a wrapper of the inbox port, no change of logic); written in FEATURE.md. The listing tells about the administration contact.

## [1.3.75] - 2026-10-30
- The list row and the reply bar name no feature: a message type a feature owns shows that feature's own glyph (app); the Arabic label of the CP card in the conversation list.

## [1.3.74] - 2026-10-30
- The chat settings menu entry asks for `browse-updates_group_chat`, so Chat declares it itself (it was declared by chat_world only: Chat alone could not be installed)

## [1.3.73] - 2026-10-30
- The administration contact: its name and picture are set on the chat settings screen (own route, the picture is checked by what it is and a replaced one is deleted) and are public config keys the app reads; the app texts drop the Technical Support and Official Messages keys and add `{name} Team`

## [1.3.72] - 2026-10-30
- Panel accounts have no username (the tests sign in and post an e-mail); the English text of from_uid says ID, the glossary word

## [1.3.71] - 2026-10-30
- The chat reaches the social add-on through its own names (social.friends_of, social.is_following, the text event social.followed) and names no other module's code; its push goes through the notifier as the event `chat.message` (title the sender, body the text), the tables block_users, pin_to_tops and chat_settings are listed, the feature name and description are translated, POST chatVideo is closed with the chat switch (the guard prefix is lower case)

## [1.3.70] - 2026-10-30
- The chat names the features it can use (inventory, vip, agencies) as optional, POST chatVideo is closed with the chat switch, the tests open their own switches and skip when a table of another feature is missing

## [1.3.69] - 2026-10-30
- Upload scope chat_video registers once per process, LISTING.md lists what the chat adds to the base

## [1.3.68] - 2026-10-30
- Wave: API and group messages go through translations (ar/en), chat_id is saved by the chat through the profile parts slot, nullable kept on the two change() migrations, app texts ship in Resources/i18n/app, LISTING.md

## [1.3.67] - 2026-10-29
- Round 8 clean-up: wire keys and the all-users notification job moved to their features, panel room widgets moved to VoiceRooms, generic wording, unused imports removed

## [1.3.66] - 2026-10-29
- Base clean-up round 7: wording, helpers and wire keys the base owned, moved into the features

## [1.3.65] - 2026-10-29
- Laravel 13: migrations and builders no longer use the removed Doctrine schema manager, unsignedDecimal or the old firstOrCreate signature

## [1.3.64] - 2026-10-28
- Laravel 13: the User/Room scope withoutAppends is now withoutProfileAppends (Eloquent Model gained its own withoutAppends); no behaviour change

## [1.3.63] - 2026-10-28
- ContactsController answers the avatar exactly as stored (empty stays an empty string, none stays null)

## [1.3.62] - 2026-10-28
- The profiles table belongs to this feature (created here, skipped where a server already has it); the features that read or alter it require profile; Chat reads the picture through the base avatar slot

## [1.3.61] - 2026-10-28
- Base-clean round 6: base menu cut, dev routes and test names removed, feature-owned code (UserFollowed, DeveloperSettings, countries, map assets, chat switch, is_mic) moved in

## [1.3.60] - 2026-10-28
- Base-clean: the admin_users / user_settings columns this feature owns are added by its own guarded migration; base text and lang cleanups

## [1.3.59] - 2026-10-28
- Base-clean: app-check keys and the levels menu gate are this feature's registrations

## [1.3.58] - 2026-10-28
- Base-clean: feature texts moved out of the base language files, small provider registrations

## [1.3.57] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.3.56] - 2026-10-27
- Base-clean round 4: dead code, files, dependencies and tables follow the features

## [1.3.55] - 2026-10-27
- Base-clean round 3: lang, scheduled commands, supervisor files, test names and base-only wording follow the features

## [1.3.54] - 2026-10-27
- Base-clean final pass: feature code and words that lived in the base moved to the features; lang, docs and fixtures follow

## [1.3.53] - 2026-10-27
- Features install alone on a base: unique keys declared as slot alters, guarded reads of users.phone, idempotent renames

## [1.3.52] - 2026-10-27
- Base-clean integration: lang groups, users columns, portal vocabulary and config seams moved into the features

## [1.3.51] - 2026-10-27
- Base clean final: public files, lang keys and helpers of the feature moved here from the base (no behaviour change).

## [1.3.50] - 2026-10-27
- Base clean final merge: the feature calls, slots and moved classes of the base clean-up waves (no behaviour change).

## [1.3.49] - 2026-10-27
- The chat answers the base through the unread-counter registry (message) and the UserSeen event (delivered mark); ShareWire moved in from the base (no behaviour change).
- Drop the test of the removed base UserRepository::sendMessageToUsers forwarder
- Asks agency.owns_agency with a default of false; agencies is an optional feature.
- Every chat event now rides a private channel (private-user.{id} or private-chat.dm.{a}_{b}, Support/ChatChannels) instead of public user-/conversation- names; same payloads.
- Realtime moved to the base hosted Pusher channel: the Centrifugo subscription token route, the channel mapper rules and ChatInbox::canSubscribe are gone; the 1:1 channel private-chat.dm.{a}_{b} is authorized in Routes/channels.php; no longer requires realtime_server.
- User hub cleanup 10-27: macros, statistics, rooms tab and list slots moved to their features; call sites and tests follow

## [1.3.43] - 2026-10-27
- The 1:1 chat tells the realtime mapper its channels (conversation-*, unread-*) and signs its own subscription token; the base's config and controller name none of it.

## [1.3.42] - 2026-10-27
- The configs saver the chat settings post to is admin/update-configs (slot config.writable_key).

## [1.3.41] - 2026-10-27
- The user_settings switches belong to their features: each declares its column (Database/user-settings-columns.json, UserSettingColumns), starts a new row at its default and answers its own key; the base keeps the row only.

## [1.3.40] - 2026-10-27
- The VIP card is asked as FeatureCalls vip.card (no behaviour change)

## [1.3.39] - 2026-10-27
- VIP card questions via MembershipCard; DayCount/PackDuration/VipDuration split; messages of this feature moved out of the base CustomNotification (no behaviour change)

## [1.3.38] - 2026-10-27
- The chat switch of the panel user answer is registered from here.

## [1.3.37] - 2026-10-27
- The Arabic-digit time and date helpers the chat used from the base helper moved in (body unchanged).

## [1.3.36] - 2026-10-27
- The hide-chat switch of the shared user form is drawn from here (users.form_field), moved from the base's form.

## [1.3.35] - 2026-10-27
- Tests that named this feature moved in from tests/ (namespaces and paths only).

## [1.3.34] - 2026-10-27
- The Hindi, Indonesian, Turkish and Urdu language files and texts were removed; the base ships Arabic and English only.

## [1.3.33] - 2026-10-27
- Its users columns now live in its own Database/users-columns.json. Declares its typed text (message, invite text, report details) in the base's text_fields: a banned word answers 422 common.banned_word.

## [1.3.32] - 2026-10-27
- Keeps its own block list (chat_blocks, black_list/*): the base holds no block between users; only rows with status on block or are copied.

## [1.3.31] - 2026-10-27
- Users balances renamed with no alias: users.di is users.coin_balance, users.coins is users.diamond_balance.

## [1.3.30] - 2026-10-27
- Registers the chat_messages index the health check expects and its settings key.

## [1.3.29] - 2026-10-30
- Answers the conversation's two users and the chat_messages index the base health check expects.

## [1.3.28] - 2026-10-30
- Tests helpers that named this feature moved into Modules/Chat/Tests (names identical; namespace and paths only).

## [1.3.27] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Chat/Tests (file names and test names identical; only the namespace and paths changed).

## [1.3.26] - 2026-10-26
- The feature's tests moved from tests/ into Modules/Chat/Tests (file names and test names identical; only the namespace and paths changed).

## [1.3.25] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.24] - 2026-10-26
- The API replies carry uid and id only (public_id / base_id are gone); the draw of the UID belongs to the UID add-on.
- The client_key rename fallback no longer writes the string 'NULL' as the column default on MariaDB older than 10.5.2.

## [1.3.23] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.22] - 2026-10-27
- Registers its own log channel (chat) when it boots, config/logging.php names none; its banner mapper tests register the banners they test.

## [1.3.21] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.20] - 2026-10-27
- Merge of parallel releases of this feature; the notes below are kept as written.

## [1.3.19] - 2026-10-27
- Re-signed after merging the uid codemod with the panel-on-the-kit views of this release (the views of this feature that moved onto the kit keep the uid wording); no behaviour change of its own.
- Merge of two parallel 1.3.18 releases (the raw RENAME COLUMN of the client_key migration, and the panel-on-the-kit views); both notes are kept under 1.3.18.

## [1.3.18] - 2026-10-27
- Chat's client_key rename uses a raw RENAME COLUMN (never Schema renameColumn, which dies on a functional index).
- The admin screens, registrations and commands of this feature follow the panel kit and the nav_tab / observer / command moves (re-signed after the uid rename).
- Chat's client_key rename uses a raw RENAME COLUMN (never Schema renameColumn, which dies on a functional index).
- Re-signed after merging the uid codemod with the panel-on-the-kit views of this release (the views of this feature that moved onto the kit keep the uid wording); no behaviour change of its own.

## [1.3.17] - 2026-10-27
- The message dedup key is client_key (it was client_uuid): Chat's own reversible migration 2026_10_28_000001 renames the column; the chat tests run it.

## [1.3.16] - 2026-10-27
- The public number of a user is uid (users.uuid renamed by the rollout migration 2026_10_28_000000); names, keys and texts that said uuid follow; no other change.

## [1.3.15] - 2026-10-26
- Its own texts (Arabic and English) now live in this feature's lang files instead of the base's.

## [1.3.14] - 2026-10-26
- More readers of the user's picture (nullsafe chains) ask the avatar place (App\Support\Avatar::of).

## [1.3.13] - 2026-10-26
- The picture of a user is asked of the avatar place (App\Support\Avatar::of) instead of reading the profile row; same picture when the profile feature is installed.

## [1.3.12] - 2026-10-26
- Re-applied on the current base: the follow and visit interfaces live in the social add-on (Modules\Social\Api); the numbers ask Social::graph() and Social::visits(); the social feature is an add-on of the profile.

## [1.3.11] - 2026-10-27
- The supervisor program(s) of its queue(s) are this feature's: Modules/Chat/deploy/supervisor/jobs/ and workers/ (the same flags as the base file they came from), gathered by docker/collect-module-supervisor.php when the module is enabled; the base's supervisor files no longer name them.
- The friends and follow checks ask Social::graph() (the interfaces moved to the social add-on).

## [1.3.10] - 2026-10-26
- Three texts of the chat settings screen (Chat Settings, Enter max messages, max message) answer in Arabic and English from this feature's own language files; no code change.

## [1.3.9] - 2026-10-25
- Tests of this feature that failed on a base installed alone moved into the module (Modules/Chat/Tests) and follow the code where it is now; no code change.

## [1.3.8] - 2026-10-25
- Contact discovery asks the identity ways (identity.lookup) who each uploaded number is instead of reading the users' phone column itself; without a way that knows numbers it shows nobody.

## [1.3.7] - 2026-10-25
- The users grid narrowing by sent messages is filled into the place PanelSlots 'users.scope' instead of a feature call the base asked.

## [1.3.6] - 2026-10-26
- No longer requires the word filter feature: the word filter is the base's own now (a text field declares itself through the base's text_fields place when the chat wants its messages checked).

## [1.3.5] - 2026-10-24
- Requires the realtime server feature (`realtime_server@^1`): the Third Party tab that chooses who gets the chat messages and the gift/game banners over the realtime server left the base for that small shared feature (owner 2026-10-23), so installing this feature installs it first. Behaviour is unchanged.

## [1.3.4] - 2026-10-23
- The panel's Default App Screen Settings offer this feature's tab through PanelSlots 'default_screen.option' (registered here) instead of the base naming it; translation keys only this feature uses moved here from the base's resources/lang.

## [1.3.3] - 2026-10-23
- Its replay wrappers load the replay helper from database/migrations/support/ by path (it ships with the migrations; a migration names no app code).

## [1.3.2] - 2026-10-23
- The translation keys only this feature's code uses moved from the base's resources/lang/<code>.json into this module's Resources/lang/<code>.json (same texts, every language): the translator reads them while the feature is enabled, and a base installed alone carries none of them.

## [1.3.1] - 2026-10-23
- Replays, on this feature's tables only, the base migrations of after its first create that touched those tables on a build with every module on (index fixes, user id widenings, double-to-decimal/bigint conversions, dead schema drops): a feature installed later on a base installed alone gets the same schema. A no-op on every server that already had the feature and on a build with every module on.

## [1.3.0] - 2026-10-22
- The chat declares `requires: word_filter`: the words the owner lists are starred out of the messages drawn in a conversation and of the last-message preview in the conversation list (the app reads them through its `BadWordsPort`; a build without the word filter draws the text as it is). The server stores and serves the text untouched.

## [1.2.0] - 2026-10-21
- Files of this module were changed by another feature's clean-r3 patch (a dashboard card, a port rename); re-signed. Behaviour is unchanged.
- The yellow banner service asks the room repository port by its base name (`App\Repositories\Room\RoomRepoInterface`, back where the base keeps it). Behaviour is unchanged.
- The paid message (the yellow banner) is not the chat's any more: it moved to the `special_message` add-on of the voice rooms (controller, request, service and routes `api/yellow-banner` / `api/rooms/yellow-banner`, which are gone). Nothing else changes.
Removed (owner 2026-10-21: the yellow banner, now the voice rooms add-on "featured message", is not chat: its controller, request, service and the routes `yellow-banner` and `rooms/yellow-banner` left the chat; and what nothing reads or writes is deleted; a table or column that holds rows is copied to `*_backup_20261021` first)
- Tables `block_users`, `pin_to_tops` and `chat_settings`; columns `chat_messages.reply_to_id/edited_at/delivered_at/read_at` and `chat_room_members.last_delivered_seq/cleared_seq/invited_by` (migration `2026_10_21_100000_drop_the_dead_chat_tables_and_columns`). The user payload `chat_setting` and the `chats` and `chatSetting` relations of the user go with them; the sync payloads no longer carry the four message columns or `cleared_seq`.
- API routes with no caller in the app: `users/list`, `find-user`, `Chat-room/accept-request`, `Chat-room/cursor`, `Chat-PinToTop` (index, store, destroy).
- Code with no caller: the pin-to-top controller, service and repository, `ChatRoomService::sendMessages/createNewChatRooms/findUsersByName/acceptRequest` (the bulk send lives in `SendMessageToAllUsers`), `ChatMessageBatchService::updateMessageStatus/updateRoomMessagesStatus/deleteOldMessagesInBatch`, the `UpdateConversationUser` event, unused scopes and relations, the empty seeder, the module's `package.json`, `webpack.mix.js`, `composer.json` and assets, `HasFactory` on entities with no factory, unused imports and commented-out code.
Changed
- The chat no longer names another feature: the room in a conversation header goes through the base port `RoomsForChat` (Null without the voice rooms: no room), the unread badge is the chat's own `UnreadMessageCounter` event (same wire name `UnreadCounterIndividual`), and "an agency owner may be messaged by strangers" asks `AgencyDirectories`.
- The two message resources share one time-zone/reply helper set (`ChatMessageV2Resource` extends `ChatMessageResource`); `CreatedAtConvert` is the one `create_at` (an unknown time-zone name is ignored).

## [1.1.0] - 2026-10-21
- Round 2 gate: the old `api/rooms/yellow-banner` path keeps the `appFeatureEnable:voice_rooms` gate it had in the base routes (the move to this module had dropped it); `api/yellow-banner` stays outside it.
- New panel screen `chat-limits` ("Chat Settings" under "Chat & Groups"): edits `max_message` (how many messages a stranger may send before the other side answers), which the chat itself reads. It used to be editable only from the world chat's settings screen, so removing `chat_world` left no screen for it. Same permission as before (`updates_group_chat`), same save route (`update-configs-group-chat`); the world chat screen still shows the field too.
- Its add-ons `chat_groups` and `chat_world` are now declared `kind: addon` with `parent: chat`.

## [1.0.2] - 2026-10-21
- Round 2 gate: the old `api/rooms/yellow-banner` path keeps the `appFeatureEnable:voice_rooms` gate it had in the base routes (the move to this module had dropped it); `api/yellow-banner` stays outside it.

## [1.0.1] - 2026-10-20
Fixed
- Security: the `chat.room.{id}` broadcast channel now refuses a user who is neither side of the room (it used to admit any signed-in user, which marked the room's messages seen, cleared its un-delete flags and fired OpenChat, wiping the victim's unread counter). The check runs before anything on the room is touched.
- The yellow banner routes (`api/yellow-banner`, `api/rooms/yellow-banner`) are no longer under the `chat` switch: the room and the stream are its callers, so closing the chat must not close them.

## [1.0.0] - 2026-10-20
First version as a whole feature (it was a module whose panel rows, ports and screens still lived in the base).
- Installs and removes by one command: `feature:install chat --apply` / `feature:remove chat --apply`. Twelve tables, the "Chat & Groups" menu (Groups, Group Messages, Chat Statistics), six permissions and 58 routes are the feature's own (`feature.json`); a switch row (`chat`) is inserted OPEN on a server that already has chat data and CLOSED on a new install.
- Moved into the feature: the chat statistics screen (`Admin/Controllers/ChatStatisticController`), the `chat.room.{id}` broadcast channel, the legacy `POST rooms/yellow-banner` route, the chat settings/admin-section migrations, the `largest_groups` view. Two migrations moved with the same names and bytes; `2026_09_05_240000` gained a `hasTable('group_chat')` guard so installing the chat alone leaves no World Chat menu row.
- The base reaches the chat through the `ChatInbox` port and two feature calls: `chat.dashboard_stats` (dashboards) and `chat.constrain_users` (the "who sent messages" narrowing of the users lists). The users lists no longer name `ChatMessage`.
- `block_users` is the chat's table (nothing else reads it).
- The paid world chat left for its own add-on `chat_world` (`Modules/ChatWorld`).
- App: the feature id is now `chat` (it was `chats`), the same as the server's.
- Behaviour with the feature installed is unchanged: same routes, names, middleware, permissions and menu order.
The groups left for their own add-on `chat_groups` (`Modules/ChatGroups`), and the chat's panel went to the screens registry.
- New port `Modules\Chat\Contracts\GroupRooms` (default `NoGroupRooms`: a group room is closed without the add-on): the posting gate, the group fan-out, the sync listing, and the two answers the report service needs. `MessageService`, `SyncController` and `ChatReportService` no longer name a group class.
- Moved out with the groups: `ChatGroup`, `ChatGroupAuditLog`, `GroupController`, `GroupService`, `GroupSystemEventService`, `GroupPolicy`, the four `BroadcastGroup*` jobs (old names kept as aliases), the group resources, the panel screens (groups, members, messages) and the statistics page, the two group tables' migrations. `ChatRoom::group` is now a relation the add-on registers.
- `chat-reports` is a `panel_screens` entry now (same route name; it gains `admin.access` and `admin.rbac` like every registry screen). The "Chat & Groups" menu section is the chat's (with a Chat Reports page); the add-ons put their rows inside it.
- The chat's words moved from `resources/lang/*.json` into `Resources/lang/*.json` (only the keys nothing else uses).
