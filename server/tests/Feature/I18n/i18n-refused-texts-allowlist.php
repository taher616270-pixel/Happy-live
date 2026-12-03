<?php

/*
 * Texts the content rule (TranslationGuard) refuses today, listed so int stays green while their owners fix them.
 * Each entry: 'file|language|key' => 'YYYY-MM-DD' (the day it stops being tolerated: after it the test fails again).
 * Fixing a text? Delete its line (the test also fails on a line whose text is no longer refused).
 * Never add a line for a text you just wrote: fix the text.
 *
 * Where the fix goes: most of these lines are NOT a bad translation. The refused text is the ENGLISH one (a placeholder glued to a
 * letter, like ":countd" or "gift:wareName", or an English text that lacks a placeholder its translations use). Fix the English
 * source (":count d", "gift :wareName"); the translations then pass as they are. Only PaymentOpay and RoomPk are bad Arabic texts; Profile, Vip and Wallet are a placeholder the English lacks.
 */
return [
    // EventChargeKing - owner: Akram (events) - ENGLISH: ":countd" -> ":count d"
    'Modules/EventChargeKing/Resources/lang/ar.json|ar|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/fa.json|fa|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/he.json|he|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/ja.json|ja|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/ko.json|ko|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/ms.json|ms|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/pl.json|pl|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/ru.json|ru|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/uk.json|uk|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/zh-CN.json|zh-CN|charge_king_reward_days_short_n' => '2026-12-04',
    'Modules/EventChargeKing/Resources/lang/zh-TW.json|zh-TW|charge_king_reward_days_short_n' => '2026-12-04',
    // EventGameWelfare - owner: Akram (events) - ENGLISH: ":dday(s)" -> ":d day(s)"
    'Modules/EventGameWelfare/Resources/lang/ar.json|ar|game_welfare_page_clock' => '2026-12-04',
    // EventWeeklyStar - owner: Akram (events) - ENGLISH: ":countd" -> ":count d"
    'Modules/EventWeeklyStar/Resources/lang/ar.json|ar|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/fa.json|fa|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/he.json|he|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/ja.json|ja|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/ko.json|ko|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/ms.json|ms|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/pl.json|pl|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/ru.json|ru|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/uk.json|uk|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/zh-CN.json|zh-CN|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/zh-TW.json|zh-TW|weekly_star_page_days_short_n' => '2026-12-04',
    // Mall - owner: Rasha - ENGLISH: "gift:wareName" -> "gift :wareName"
    'Modules/Mall/Resources/lang/ar.json|ar|wareGiftNotification' => '2026-12-04',
    // Profile - owner: base team (John) - ENGLISH lacks :name that the Arabic uses: add it to the English, or drop it from the Arabic
    'Modules/Profile/Resources/lang/ar/api.php|ar|api.welcome' => '2026-12-04',
    // RoomPk - owner: Abdallah (fixed in his branch: delete this line when it merges) - ARABIC: hidden bidi marks in the key text
    'Modules/RoomPk/Resources/i18n/app/ar.json|ar|The PK was ended' => '2026-12-04',
    // Wallet - owner: Walid - ENGLISH lacks :amount that the Arabic uses: add it to the English, or drop it from the Arabic
    'Modules/Wallet/Resources/lang/ar.json|ar|packs.purchase_description' => '2026-12-04',
];
