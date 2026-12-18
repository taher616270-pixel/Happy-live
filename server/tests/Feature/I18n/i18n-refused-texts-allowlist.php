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
    'Modules/EventChargeKing/Resources/lang/he.json|he|charge_king_reward_days_short_n' => '2026-12-04',
    // EventGameWelfare - owner: Akram (events) - ENGLISH: ":dday(s)" -> ":d day(s)"
    // EventWeeklyStar - owner: Akram (events) - ENGLISH: ":countd" -> ":count d"
    'Modules/EventWeeklyStar/Resources/lang/ar.json|ar|weekly_star_page_days_short_n' => '2026-12-04',
    'Modules/EventWeeklyStar/Resources/lang/he.json|he|weekly_star_page_days_short_n' => '2026-12-04',
];
