# Changelog: word_filter

## [1.1.10] - 2026-12-01
- The language field of the add form and the tabs of the screen name the languages in the panel's language (Arabic panel: العربية، الإنجليزية، الألمانية) instead of the stored Latin name or code. The stored value stays the code. A test pins both.
- حقل «اللغة» في فورم الإضافة وأسماء التابات بقت بلغة اللوحة (العربية، الإنجليزية، الألمانية) بدل الاسم اللاتيني أو الكود، والقيمة المخزّنة لسه هي الكود.

## [1.1.9] - 2026-12-01
- The screen no longer opens on a page of insults. It opens on the tab of the panel's own language (it opened on the default language, which is English). Every word is drawn masked (first and last letter, stars between) until the admin presses "Show words"; the edit form still shows the word whole. Tests pin both and the escaping of a word with markup.
- الشاشة ما بقتش بتفتح على صفحة شتائم: بتفتح على تاب لغة اللوحة نفسها (كانت بتفتح على اللغة الافتراضية يعني الإنجليزية)، وكل كلمة بتظهر مخفية (أول حرف وآخر حرف والباقي نجوم) لحد ما الأدمن يدوس «إظهار الكلمات»، وفورم التعديل لسه بيعرض الكلمة كاملة.

## [1.1.8] - 2026-11-23
- The Arabic for the typed-message refusal ("Your message was not sent") was missing, so a room message refused for a word read English to an Arabic user. A test pins an Arabic for each of the six refusal texts.

## [1.1.7] - 2026-11-21
- FEATURE.md says how a feature passes the field to the app check (allowsIn(text, field:) and the allowed values); the app has tests on the text shown for each field and on the place entry.

## [1.1.6] - 2026-11-21
- A room name with a forbidden word read "Your message was not sent" (the chat text). The app now has a refusal text per field (name, comment, reel, moment) and a general one, in Resources/i18n/app (Arabic; English is the key). The old message key stays for the older apps.

## [1.1.5] - 2026-11-21
- The feature installs on a clean server again: the split migration changed the `word` column (`->change()`, nullable), which the installer refuses on any install. The column now keeps the shape it was created with and every row the lists write holds its own word there ({lang: term}, on every save), so the table is only added to. An old row keeps the JSON it held. A test pins that no migration of the feature reads as destructive.

## [1.1.4] - 2026-11-21
- The lone يلعن ("curse", as in "God curse the devil") and وسخ ("dirty", as in "the place is filthy") leave the Arabic list; their insults stay or come in: يلعن ابوك, يلعن امك, يلعن دينك, يلعن شكلك, يا وسخ, ابن الوسخة.
- The teasing between friends leaves it too (an everyday joke in an Egyptian voice room; the admin adds them by hand if he wants): انت غبي, يا غبي, انت عبيط, يا عبيط, يا اهبل, يا هبيلة, واحد اهبل, يا حمار, ya 7mar, يا تافه, يا جزمة, يا كذاب, يا حرامي. The insults of family and honour, the heavy ones and calling someone an unbeliever stay.

## [1.1.3] - 2026-11-21
- The rule for the starter lists is everyday use: a lone word with an everyday meaning stays out (dog, animal, stupid, thief), the insult made of it, or a plain insult with no everyday meaning, is refused. The Arabic list takes back the compound and plain insults (son of a dog, son of the woman, you animal, you stupid, vile, scoundrel, dirty, curse his father, "all of you are kids", "this is your mother"...) with their Franco spellings, and loses three ordinary words (خول: to delegate, ضرب عشرة: arithmetic, زامل: a name and a verb).
- English loses the news and medical words, as Arabic did: rape, penis, sex (anus was already out).
- A test pins both sides on the seeded lists.

## [1.1.2] - 2026-11-21
- The starter lists keep the plainly sexual and filthy words only: a word with an everyday use leaves them, since a person writes it in a profile or a room (Arabic: dog, animal, donkeys, crazy, stupid, thief, liar, dirty, rubbish, cursed, nipples, lioness...; English: dick (a name), tit (a bird), cum (with), kraut; German: schwanz; Chinese: 操你, 去死, 做爱, 王八, 牛逼, 装逼, 泥马, 色情, 妓女, 自慰, which sit inside ordinary words once a Chinese word is found anywhere in a text).
- The halfway-stop test stops at the row's second new row, so it holds the transaction too.

## [1.1.1] - 2026-11-21
- The split of the old rows is safe to stop: each row is split in one transaction, the new rows first and the row's own word last, so a run that stops halfway loses no word and the next run finishes it.
- A language key in capitals (`EN`) is its language (`en`), not a word left out of every list.
- No row is removed by the split any more: a row whose words are all held by other rows stays as it was (in no list), with its replacement and old `word`.
- A word written in Chinese or Japanese characters is found inside a text (those scripts put no space between words: "你是傻逼啊"); a word of a spaced script is still found whole only. The app matches the same way.
- The starter lists lose the words that are a name or an ordinary word in one of our languages (every list is checked against every text, the profile name too): for example haji, osama, wang, sanchez, negro, gora, suck, crash, demon in English, pede and cul in French, randi and lund in Urdu, fick in German, the Chinese 妈的 and 日你.

## [1.1.0] - 2026-11-21
- A list per language (owner 11-21): the screen has a tab for every language, each the words of that language only; the admin adds words by hand (one per line) and deletes or switches off a word, one list never touching another.
- A row is one word of one language (`lang`, `term`). The migration splits every old row ({code: word}) into one row per word, the same word twice in one language becoming one row (active when any was); nothing is lost, and the old `word` column stays, no longer read.
- Starter lists for fifteen languages (ar, bn, de, en, es, fa, fr, hi, id, ko, pt, ru, tr, ur, zh), into an empty table only; the English one without its repeated and broken lines. A word that is an ordinary word in another language is left out, since the app and the server check every list.
- The chat is out of the filter (its own release, chat 1.21.48); the reels and the moments give their typed fields.

## [1.0.4] - 2026-10-30
- The market page (listing in twelve languages) and the HTTP flow test; no change in behaviour.

## [1.0.3] - 2026-10-30
- The name and description come from the feature's own text file in English and Arabic; the edit form shows the words already saved; the app reads the server's refusal code `word_filter.banned_word`.

## [1.0.2] - 2026-10-30
- The nickname (a copy of the name) is gone from the panel screens and searches; the gender is read from the user, not the profile row; no other change.

## [1.0.1] - 2026-10-27
- Base-clean round 5: schema baseline, replays, converge migrations, install fixes

## [1.0.0] - 2026-10-27
- First release: the word filter becomes a feature of its own. A list of words per language you edit from the panel (Users > Word Filter), the gate that refuses a request whose declared text field holds a listed word (422 `word_filter.banned_word`, in the user's language), and the public list the app downloads (`GET api/bad-words`). Other features say which fields carry typed text in the `text.fields` panel slot; a form that must refuse a banned name asks the `text.check` slot. Without it nothing is checked and `api/bad-words` does not exist. Servers that already have the screen keep their words, their permissions and every role's grant.

Every released version of this module, newest first. The date is the day the version was released; the notes are what a buyer reads.
