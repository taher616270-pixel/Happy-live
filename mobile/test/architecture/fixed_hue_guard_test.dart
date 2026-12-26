import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// "No fixed colour written" does not mean "the screen matches the panel" (on the levels page: a page that is dark in
/// both looks, with a gold card and a green card, passed every colour guard). This guard closes the ways a feature stays the same
/// when the panel says otherwise:
///
///  * `AppScaffold(fixedDark: true)` makes the whole page dark in both looks. Only a picture, a video or a camera needs that, and those
///    paint with the dark roles themselves (below), so no feature passes `fixedDark: true`.
///  * `AppRole.fixedDark*` / `AppRole.fixedAccent` / `PanelColors.of(...)` read a column of the panel whatever the look in force is. The dark
///    column belongs to the media pages listed in [_media]; everything else paints from the roles of the look (`AppRole.surface`, `accent`,
///    `textPrimary` ...). The light column, `AppRole.fixedLight` (or `PanelColors.of(Brightness.light)`), is the same fixed read the other way
///    (a white card on a dark page): a file that reads it says why in [_lightColumn].
///  * The palette in force kept under a name (`final r = ColorManager.role; r.gold`) hides a warm role from a scan of one line. A warm role is
///    never read off a name the palette is kept under: it is `AppRole.gold`, which the registry counts.
///  * The warm roles (`AppRole.gold`, `goldDeep`, `amber`, `amberDeep`, `orange`, `orangeDeep`) keep their hue whatever colour the panel
///    gives the buyer. Red, green and gold keep their hue for a MEANING (an error, a success, a coin, VIP) on a
///    small mark (a text, an icon, an edge, a badge); never on a card, a page, a header, a main button or a tab. [_warm] is the registry.
///
/// Why the warm roles are a registry and not a rule about where they are painted: a syntax rule cannot tell a mark that carries a meaning
/// (a coin amount) from the same role painted as a card or a page, because the paint reaches the screen through a getter, a parameter or
/// a local. Measured on the 203 uses of the hue roles: "a hue as the background of a card" sees 13 of the 136 decorative ones and flags 10
/// meaningful ones. A baseline has no false positive: every file says what it reads today and what for; one read more (or a file with no
/// row) fails, and whoever adds one, even for a coin, writes the row and the reason. `danger`, `success`, `warning` and `signal` stay free:
/// they are states, and a state is a meaning.

/// A page of a feature that is dark in both looks: any value but a literal `false`.
final _fixedDarkPage = RegExp(r'\bfixedDark\s*:\s*(?!\s|false\b)');

/// A read of the dark column of the panel: a role of the kit, or the palette itself asked for anything but the light column (the look in
/// force is a role of the kit too: `AppRole.surface`, not `PanelColors.of(AppThemeMode.brightness)`).
final _fixedDarkRole = RegExp(r'\bAppRole\.(?:fixedDark\w*|fixedAccent)\b|\bPanelColors\.of\((?!\s*Brightness\.light\s*\))');

/// A read of the light column of the panel, whatever the look in force is: by the kit's name or by the palette itself.
final _fixedLightRole = RegExp(r'\bAppRole\.fixedLight\b|\bPanelColors\.of\(\s*Brightness\.light\s*\)');

/// The name the palette in force is kept under: `final r = ColorManager.role;`, `PanelPalette get _r => ColorManager.role;`. A role read on the
/// spot (`ColorManager.role.shimmerBase`) names nothing.
final _heldAs = RegExp(r'\b(\w+)\s*(?:=>|=)\s*ColorManager\.role\b(?!\s*\.\s*\w)');

/// A read of a warm role: through the kit, or off the palette in force.
final _warmRole = RegExp(r'\b(?:AppRole|ColorManager\.role)\.(?:gold|goldDeep|amber|amberDeep|orange|orangeDeep)\b');

/// Features that still pass `fixedDark: true`. A feature goes to zero when its owner is done; the table is empty (the two pages of
/// `levels` went to the roles of the look).
///
/// `chats: 1` and `messages: 1` are image viewers (the full-screen image of an admin message, the image of a chat message): a picture is dark in both looks by nature,
/// the same reason those files are in [_media]. They were a raw black `Scaffold` before the pages moved to `AppScaffold(fixedDark: true)`.
const _fixedDarkPageCeilings = <String, int>{
  'chats': 1,
  'messages': 1,
};

/// Screens that ARE media: a picture or video viewer, the story viewer and composer, an upload shown over a thumbnail. Dark in both
/// looks by nature, so they read the dark roles.
const _media = <String>{
  'features/animated_media/dev/animated_media_dev_page.dart', // the ground the animation samples play on: a faint white glow is invisible on the light page
  'features/chat_stories/presentation/story_compose_screen.dart',
  'features/chat_stories/presentation/story_look.dart', // the fill of a text status and the ink it must keep 4.5:1 against: the status screens are dark by design
  'features/chat_stories/presentation/story_reply_card.dart',
  'features/chat_stories/presentation/story_viewer_screen.dart',
  'features/chats/presentation/admin_contact/widgets/admin_message_card.dart', // the full-screen image of an admin message
  'features/family/presentation/family_rank/view/components/top_user_item.dart', // the name plate laid over the frames and avatars of the podium (a picture overlay)
  'features/messages/presentation/media_preview/media_preview_screen.dart',
  'features/messages/presentation/messages/view/widgets/message_image_widget.dart',
  'features/messages/presentation/messages/view/widgets/message_video_widget.dart',
  'features/messages/presentation/messages/view/widgets/upload_overlay.dart',
  'features/ranking/ranking_colors.dart', // `underArt`: the colour under a board picture, until the picture loads
  _roomStorePage, // the ground of a mic's picture: the seat art is white, so it is lost on the light card
};

const _roomStorePage = 'features/room_backgrounds/presentation/view/room_store_page.dart';

/// A row whose file came with a later version of its feature: the row, and a file only the versions before it have. The base is updated on
/// its own, so a buyer may still hold the older feature: there the row names nothing yet. Once the older file is gone the row is checked again.
const _olderVersionHas = <String, String>{
  _roomStorePage: 'features/room_backgrounds/room_background_store_kind.dart',
};

/// Debt: a file that reads the dark roles and is not media. It may never read more than its number; when it goes down, lower the number.
const _debt = <String, int>{
  // a dialog that stays dark only when it is opened over a room: the room is out for now
  'features/wallet/spend/spend_confirm_dialog.dart': 3,
  // the last-resort gradient of a page the panel paints (no picture, no gradient cached) when a screen pins its colours: it ends in the dark page in both
  // looks. It sat in `core/widgets`, which this guard did not read until now (a warm read there went unseen too).
  'core/widgets/body_theme_background.dart': 1,
};

/// What one file may read of the warm roles, and what for.
///  * [meaning]: the hue IS the information (a coin amount, a VIP mark, the first-place star, a warning). It stays.
///  * [decor]: the paint of a card, a tab, a ring, a link, a spinner ... It was a fixed colour that became a role mechanically. Its owner
///    moves it to `AppRole.accent` / `accentText` / `surface` (the replacement is written in [what]) and lowers the number.
///  * [borderline]: the identity of a banner or a message inside a room. Left as it is for now.
/// The ceiling of the file is the three together.
class _Warm {
  const _Warm({this.meaning = 0, this.decor = 0, this.borderline = 0, required this.what});

  final int meaning;
  final int decor;
  final int borderline;
  final String what;

  int get ceiling => meaning + decor + borderline;
}

/// The registry, by feature, measured on the tree (129 reads in 36 files: 9 meaning, 13
/// borderline, 107 decor) and moved as the batches were merged: levels_colors.dart out, the 7 lucky_box files in, the two
/// mall coin amounts in as meaning, the three wallet rows out, the buy button of the gateway packages in and
/// lucky_box_view.dart out, the three rating stars of the support chat in as meaning; the 6 lucky_box rows and the two ranking rows
/// out at zero reads, invite_income_card.dart and lucky_box_assets.dart in as meaning, the agency wallet's warning out
/// (the warning's wash and ink, AppRole.warning). Now 117 reads in 38 files: 16 meaning, 13
/// borderline, 88 decor. A file that is not here reads none.
/// When an owner is done with a row, lower it (delete it at zero).
/// A key that ends with `/` is a folder: its files are counted together, under that one row.
const _warm = <String, _Warm>{
  // ---- agency
  'features/agency/agency_colors.dart': _Warm(
    decor: 1,
    what: 'gold3 (amber): paint of a stat tile and of a rank number -> AppRole.accent; the coins number of a rank reads AppRole.gold itself',
  ),
  'features/agency/presentation/host_agency/view/widgets/target_stats_grid.dart': _Warm(
    decor: 1,
    what: 'value and edge of a stat tile, one colour per tile -> AppRole.accent for all of them; the icon tells them apart',
  ),
  'features/agency/presentation/search_agency_screen/view/visitor/agency_visitor_view.dart': _Warm(
    meaning: 6,
    what: 'approved design: the gold ring of the agency card and the gold gradient of the letter avatar (3 reads), the podium ring of the star ranking (1st gold, 3rd bronze), the crown over the first star (the rating star went with the diamonds line, 57dbb9be9)'
  ),
  'features/agency/presentation/ranking/old/old_rank_agency_body.dart': _Warm(
    decor: 4,
    what: 'bgColor argument that OldAgencyRankContainerWidget never reads -> drop the argument and the parameter',
  ),

  // ---- customer_service
  'features/customer_service/support/presentation/support_chat_page.dart': _Warm(
    meaning: 1,
    what: 'the five stars of the rating a person gave a support chat, filled up to the rating: the amber star IS the rating',
  ),
  'features/customer_service/support/presentation/support_history_page.dart': _Warm(
    meaning: 1,
    what: 'the star beside the rating a person gave a past support chat in the history list',
  ),
  'features/customer_service/support/widgets/support_rating_sheet.dart': _Warm(
    meaning: 1,
    what: 'the five stars of the sheet where a person rates a support chat: amber up to the number chosen, quiet ink after it',
  ),

  // ---- games
  'features/games/presentation/games/view/components/games_tab_view_body.dart': _Warm(
    meaning: 1,
    what: 'coins balance text (stays)',
  ),

  // ---- gift
  'features/gift/gift_colors.dart': _Warm(
    borderline: 5,
    what: 'gold gradient and coin of the gift price banner inside the room: the banner IS gold (left as it is for now)',
  ),
  'features/gift/presentation/messages/gift_chat_line_view.dart': _Warm(
    decor: 1,
    what: 'mention highlight in a gift line of the room chat -> AppRole.accentText',
  ),
  'features/gift/presentation/supporters/widgets/supporter_podium_card.dart': _Warm(
    meaning: 1,
    what: 'total coins of a supporter: the text and the coin icon',
  ),
  'features/gift/presentation/supporters/widgets/supporter_row.dart': _Warm(
    meaning: 1,
    what: 'total coins of a supporter: the text and the coin icon',
  ),
  'features/gift/presentation/view/component/normal_gift/gift_bottom_bar.dart': _Warm(
    decor: 2,
    what: '"charge" link text -> AppRole.accentText; fallback fill of the send button -> AppRole.accent',
  ),
  'features/gift/presentation/view/component/normal_gift/gift_view_biger.dart': _Warm(
    decor: 3,
    what: 'accent of the loading and error views -> default; the "expires in N days" chip -> AppRole.accent + AppRole.onAccent',
  ),
  'features/mall/presentation/component/store_vip_badge.dart': _Warm(
    meaning: 3,
    what: 'the VIP badge of a store card: the gold pill (its gradient, its ink and its shadow) is the VIP mark',
  ),
  'features/gift/presentation/view/component/normal_gift/gift_vip_badge.dart': _Warm(
    meaning: 1,
    what: 'the VIP badge of a gift',
  ),
  'features/gift/presentation/view/component/normal_gift/normal_candy.dart': _Warm(
    decor: 2,
    what: 'fallback colour when the server sends no gradient -> AppRole.accent',
  ),
  'features/gift/presentation/view/gift_sheet_base_design.dart': _Warm(
    decor: 17,
    what: 'selection rings (user, gift, count), seat badge and "all" button, selected price, "charge" link and arrow, send button edge, '
        'dialog edge -> AppRole.accent / accentText / primaryEdge / border',
  ),
  'features/gift/presentation/view/gift_sheet_modern_design.dart': _Warm(
    decor: 23,
    what: 'as the base design, plus the level bar inside the sheet, the selected tab label and the gold gradient of the send button '
        '-> AppRole.accent / accentText / primaryEdge / border, onAccent on the button',
  ),
  'features/gift/presentation/view/gift_sheet_page.dart': _Warm(
    decor: 6,
    what: 'loading accent, "charge" link and arrow, selection ring, send button edge, dialog edge -> AppRole.accent / accentText / primaryEdge / border',
  ),
  'features/gift/presentation/view/widgets/gifts_section_description_header.dart': _Warm(
    meaning: 1,
    what: 'highlighted coins number (stays); the section header has no VIP link any more',
  ),
  'features/gift/presentation/view/widgets/most_used_gift_view.dart': _Warm(
    decor: 2,
    what: 'accent of the loading and empty views -> leave the default (AppRole.accent)',
  ),

  // ---- invitation
  'features/invitation/presentation/view/widgets/invite_income_card.dart': _Warm(
    meaning: 1,
    what: 'the colour of a coins amount (the gold of the coin, ink-checked 3:1 on the card): a coin keeps its hue whatever colour the buyer picked',
  ),

  // ---- live
  'features/live/presentation/component/messages/live_messages_view.dart': _Warm(
    meaning: 3,
    what: 'the @mention in a broadcast chat line, over the video: the gold IS the information (you were named); the line is a small text mark',
  ),
  'features/live/presentation/live_room_screen.dart': _Warm(
    decor: 1,
    what: 'primary of the live kit theme -> AppRole.accent once the kit takes a role from the look (the edit badge on the cover went to AppRole.accent: a sign of editing is not information)',
  ),

  // ---- lucky_box
  'features/lucky_box/lucky_box_assets.dart': _Warm(
    meaning: 1,
    what: 'coinOnSheet: the gold of a coin amount on the send sheet picture, while it reads 4.5:1 there; a coin keeps its hue whatever colour the buyer picked',
  ),

  // ---- lucky_gift
  'features/lucky_gift/lucky_gift_colors.dart': _Warm(
    borderline: 3,
    what: 'gold gradient of the lucky win banner inside the room: the banner IS gold (left as it is for now)',
  ),
  'features/lucky_gift/presentation/messages/lucky_gift_winner_view.dart': _Warm(
    borderline: 5,
    what: 'the lucky win message in the room chat: a gold picture, the text and its glow (left as it is for now)',
  ),
  'features/lucky_gift/presentation/view/component/gift_banners/new_lucky_gift_winner_banner.dart': _Warm(
    meaning: 1,
    what: 'coins won: the amount text',
  ),
  'features/lucky_gift/presentation/view/component/lucky_gift/lucky_candy.dart': _Warm(
    decor: 3,
    what: 'fallback colour of the candy circles -> AppRole.accent',
  ),
  'features/lucky_gift/presentation/view/component/lucky_gift/lucky_gift_animation.dart': _Warm(
    decor: 2,
    what: 'placeholder circle while there is no picture -> AppRole.surfaceSunken',
  ),

  // ---- payment_gateways
  'features/payment_gateways/presentation/gateway_packages_section.dart': _Warm(
    decor: 2,
    what: 'fill of the buy button of a coin package and the ink on it -> AppRole.accent + onAccent',
  ),

  // ---- room_medals
  'features/room_medals/room_medals_section.dart': _Warm(
    decor: 4,
    what: 'selection ring and tick of the medal that is worn -> AppRole.accent',
  ),

  // ---- profile: the looks of the me page (the coin banner, VIP and wealth chips moved here from the themes feature)
  'features/profile/me_looks/palette/': _Warm(
    meaning: 1,
    what: 'the crown of the VIP strip (the design of the theme): a VIP mark, amber on the dark hexagon, one read',
  ),
  'features/profile/me_looks/me_colors.dart': _Warm(
    decor: 6,
    what: 'full-width coin balance banner, VIP tile and wealth tile (gradients) -> AppRole.accent',
  ),

};

/// Why a file reads what it reads, and how many times.
class _Why {
  const _Why(this.count, this.why);

  final int count;
  final String why;
}

/// Files that read the LIGHT column of the panel (`AppRole.fixedLight`) on purpose, and why. A page follows the look in force; the
/// light column inside a dark look is a white card on a dark page, so each read has its reason here, and a file that is not here reads none.
const _lightColumn = <String, _Why>{
  // ---- setting
  'features/setting/presentation/account_setting/view/widgets/account_bind_rows.dart': _Why(
    1,
    'the disc under a sign-in mark drawn for a light ground (the Google G, the Facebook f: an entry that says plateOnDark), on the dark look only; '
    'a brand mark is not recoloured, so it sits on a light disc',
  ),
};

/// Decor and borderline reads only go down: the sums of [_warm] may never pass these. Lower them when an owner lowers a row. A new read that
/// is a real meaning (a coin, VIP) goes in as `meaning:` with its reason; it does not touch these.
const _decorCeiling = 83;
const _borderlineCeiling = 13;

String _code(String line) => line.replaceFirst(RegExp(r'(?<!:)//.*$'), '');

/// The three files that define the roles: they name every role, and the dark column, by definition.
const _definitions = <String>{'core/ui/app_tokens.dart', 'core/ui/color_manager.dart', 'core/ui/panel_colors.dart'};

/// Every `.dart` file under `lib/src` that is not generated: path under `lib/src`, its lines of code. `core/ui`, the kit, implements
/// `fixedDark` and the dark roles and is left out unless [kit] asks for it (the warm roles are for the kit too: it paints no warm decoration);
/// the three files of [_definitions] are always left out. `core/widgets` and the rest of `core` are read like a feature.
Iterable<MapEntry<String, List<String>>> _sources({bool kit = false}) sync* {
  for (final f in Directory('lib/src').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
    final path = f.path.replaceAll(r'\', '/').substring('lib/src/'.length);
    if (!path.endsWith('.dart') || path.endsWith('.g.dart') || _definitions.contains(path)) continue;
    if (path.startsWith('core/ui/') && !kit) continue;
    final List<String> lines;
    try {
      lines = f.readAsLinesSync();
    } on FileSystemException {
      continue; // a file another test writes and deletes while this one scans (the probe of the kit guard)
    }
    yield MapEntry(path, lines.map(_code).toList());
  }
}

/// False for a row under `features/<name>/` when that feature's folder is not in this tree; true for every other row.
bool _featureInstalled(String path, bool Function(String path) exists) {
  final parts = path.split('/');
  return parts[0] != 'features' || exists('features/${parts[1]}');
}

/// The row a file is counted under: its own path, or the folder that has one row for all its files.
String _warmKey(String path) {
  final folder = path.substring(0, path.lastIndexOf('/') + 1);
  return !_warm.containsKey(path) && _warm.containsKey(folder) ? folder : path;
}

bool _onDisk(String path) => FileSystemEntity.typeSync('lib/src/$path') != FileSystemEntityType.notFound;

/// The rows whose file is gone from a feature that is here.
List<String> _missingRows(Iterable<String> rows, {bool Function(String path) exists = _onDisk}) => [
      for (final p in rows)
        if (_featureInstalled(p, exists) && !exists(p) && !(_olderVersionHas.containsKey(p) && exists(_olderVersionHas[p]!))) p,
    ];

String _folder(String path) {
  final parts = path.split('/');
  return parts[0] == 'features' ? parts[1] : parts[0];
}

void main() {
  test('the scans know what they look for', () {
    expect(_fixedDarkPage.hasMatch('const AppScaffold(fixedDark: true, title: t)'), isTrue);
    expect(_fixedDarkPage.hasMatch('AppScaffold(fixedDark: isDark,'), isTrue, reason: 'a variable is a way round the literal');
    expect(_fixedDarkPage.hasMatch('AppScaffold(fixedDark: false)'), isFalse);
    expect(_fixedDarkPage.hasMatch('this.fixedDark = false,'), isFalse);
    expect(_fixedDarkRole.hasMatch('color: AppRole.fixedDarkBg,'), isTrue);
    expect(_fixedDarkRole.hasMatch('AppRole.fixedDarkText.withValues(alpha: 0.3)'), isTrue);
    expect(_fixedDarkRole.hasMatch('color: AppRole.fixedAccent'), isTrue);
    expect(_fixedDarkRole.hasMatch('final dark = PanelColors.of(Brightness.dark);'), isTrue, reason: 'the palette is the other way to the dark column');
    expect(_fixedDarkRole.hasMatch('final dark = PanelColors.of(mode);'), isTrue, reason: 'a variable can be the dark column: only the literal light column is another thing');
    expect(_fixedDarkRole.hasMatch('final l = PanelColors.of(Brightness.light);'), isFalse, reason: 'the light column is not the dark one (and has its own scan)');
    expect(_fixedDarkRole.hasMatch('PanelColors.of( Brightness.light ).card'), isFalse);
    expect(_fixedDarkRole.hasMatch('color: AppRole.surface'), isFalse);
    expect(_fixedLightRole.hasMatch('decoration: BoxDecoration(color: PanelColors.of(Brightness.light).card)'), isTrue);
    expect(_fixedLightRole.hasMatch('PanelColors.of( Brightness.light )'), isTrue);
    expect(_fixedLightRole.hasMatch('decoration: BoxDecoration(color: AppRole.fixedLight.card)'), isTrue, reason: 'the kit\'s name of the light column');
    expect(_fixedDarkRole.hasMatch('AppRole.fixedLight.card'), isFalse, reason: 'the light column is not the dark one');
    expect(_fixedLightRole.hasMatch('final dark = PanelColors.of(Brightness.dark);'), isFalse);
    expect(_fixedLightRole.hasMatch('final dark = PanelColors.of(mode);'), isFalse);
    expect(_heldAs.firstMatch('final r = ColorManager.role;')?.group(1), 'r', reason: 'the palette into a variable: the read of a role off it is on another line');
    expect(_heldAs.firstMatch('static PanelPalette get _r => ColorManager.role;')?.group(1), '_r');
    expect(_heldAs.firstMatch('  final brand = ColorManager.role;')?.group(1), 'brand');
    expect(_heldAs.hasMatch('color: ColorManager.role.shimmerBase,'), isFalse, reason: 'a role read on the spot names nothing');
    expect(_heldAs.hasMatch('final shimmer = ColorManager.role.shimmerBase;'), isFalse);
    expect(_heldAs.hasMatch('ColorManager.roleOf(x)'), isFalse);
    expect(_code("final u = 'https://x.y'; // AppRole.fixedDarkBg"), contains('https://x.y'));
    expect(_code('  // AppRole.fixedDarkBg'), isNot(contains('fixedDark')));
  });

  test('the warm scan sees every warm role, once each, and nothing else', () {
    for (final role in ['gold', 'goldDeep', 'amber', 'amberDeep', 'orange', 'orangeDeep']) {
      expect(_warmRole.hasMatch('color: AppRole.$role,'), isTrue, reason: 'the scan misses AppRole.$role');
      expect(_warmRole.hasMatch('final c = ColorManager.role.$role;'), isTrue, reason: 'the palette in force is another way to AppRole.$role');
    }
    expect(_warmRole.allMatches('[AppRole.gold, AppRole.goldDeep]').length, 2, reason: 'a role and its deep pair are two reads, not one');
    expect(_warmRole.hasMatch('AppRole.amber.withValues(alpha: 0.5)'), isTrue);
    for (final ok in [
      'color: AppRole.accent,',
      'color: AppRole.danger,',
      'color: AppRole.success,',
      'color: AppRole.warning,',
      'color: AppRole.signal,',
      'color: AppRole.goldish,',
      'color: ColorManager.gold,',
      'color: LegacyColors.gold,',
      'VipLevelLook(colors).gold',
    ]) {
      expect(_warmRole.hasMatch(ok), isFalse, reason: 'not a read of a warm role: $ok');
    }
    expect(_warmRole.hasMatch(_code('  // AppRole.gold is the coin')), isFalse, reason: 'a comment is not a read');
  });

  test('no feature passes fixedDark: true beyond its number', tags: 'look-ratchet', () {
    final perFolder = <String, List<String>>{};
    for (final s in _sources()) {
      for (var i = 0; i < s.value.length; i++) {
        if (_fixedDarkPage.hasMatch(s.value[i])) (perFolder[_folder(s.key)] ??= []).add('${s.key}:${i + 1}  ${s.value[i].trim()}');
      }
    }
    final over = <String>[];
    perFolder.forEach((folder, lines) {
      final ceiling = _fixedDarkPageCeilings[folder] ?? 0;
      if (lines.length > ceiling) over.add('$folder: ${lines.length} > $ceiling\n  ${lines.join('\n  ')}');
    });
    expect(ArchScope.fromEnvironment().mine(over), isEmpty, reason: 'a page that is dark in both looks is a picture, a video or a camera; paint the rest from the roles of the look:\n${over.join('\n')}');
  });

  test('only media pages read the dark roles, the others stay under their number', tags: 'look-ratchet', () {
    final over = <String>[];
    for (final s in _sources()) {
      if (_media.contains(s.key)) continue;
      final hits = <String>[];
      for (var i = 0; i < s.value.length; i++) {
        for (final _ in _fixedDarkRole.allMatches(s.value[i])) {
          hits.add('${s.key}:${i + 1}  ${s.value[i].trim()}');
        }
      }
      final ceiling = _debt[s.key] ?? 0;
      if (hits.length > ceiling) over.add('${s.key}: ${hits.length} > $ceiling\n  ${hits.take(6).join('\n  ')}');
    }
    expect(ArchScope.fromEnvironment().mine(over), isEmpty,
        reason: 'AppRole.fixedDark* keeps a surface dark in both looks. Use AppRole.surface / surfaceSunken / textPrimary / accent (the roles of the look), '
            'or list the file in _media if it is a picture, a video or a camera:\n${over.join('\n')}');
  });

  test('a warm role is read exactly as many times as the row of _warm says (more or fewer)', tags: 'look-ratchet', () {
    final over = <String>[];
    final fewer = <String>[];
    final reads = <String, List<String>>{};
    for (final s in _sources(kit: true)) {
      final hits = reads.putIfAbsent(_warmKey(s.key), () => <String>[]);
      for (var i = 0; i < s.value.length; i++) {
        for (final _ in _warmRole.allMatches(s.value[i])) {
          hits.add('${s.key}:${i + 1}  ${s.value[i].trim()}');
        }
      }
    }
    for (final MapEntry(:key, value: hits) in reads.entries) {
      final ceiling = _warm[key]?.ceiling ?? 0;
      if (hits.length != ceiling) (hits.length > ceiling ? over : fewer).add('$key: ${hits.length} reads, the row says $ceiling\n  ${hits.take(6).join('\n  ')}');
    }
    expect(ArchScope.fromEnvironment().paidOff(fewer), isEmpty, reason: 'a warm read went: lower the row of _warm:\n${fewer.join('\n')}');
    expect(ArchScope.fromEnvironment().mine(over), isEmpty,
        reason: 'gold, amber and orange (and their deep pairs) keep their hue whatever colour the buyer picks: they are for a coin or VIP on a small mark. '
            'A card, a page, a header, a tab, a button, a ring, a link or a spinner takes AppRole.accent / accentText / surface / border. '
            'If this IS a coin or a VIP mark, add the file to _warm with `meaning:` and say what it is:\n${over.join('\n')}');
  });

  test('every row of _warm says what it is for', () {
    final silent = [
      for (final e in _warm.entries)
        if (e.value.ceiling <= 0 || e.value.what.trim().length < 12) e.key,
    ];
    expect(silent, isEmpty, reason: 'a row has at least one read and a reason (what the hue paints, and for decor what replaces it):\n${silent.join('\n')}');
  });

  test('decor reads of a warm role only go down', () {
    final decor = _warm.values.fold<int>(0, (sum, w) => sum + w.decor);
    expect(decor, lessThanOrEqualTo(_decorCeiling),
        reason: 'a warm role painted as decor never goes up: $decor > $_decorCeiling. A coin or a VIP mark is `meaning:`; decor is moved to the roles of the look');
  });

  test('borderline reads of a warm role only go down', () {
    final borderline = _warm.values.fold<int>(0, (sum, w) => sum + w.borderline);
    expect(borderline, lessThanOrEqualTo(_borderlineCeiling),
        reason: 'the identity of a banner in a room is not for new files: $borderline > $_borderlineCeiling');
  });

  test('the light column of the panel is read only where a row of _lightColumn says why, and never more than the row', tags: 'look-ratchet', () {
    final over = <String>[];
    for (final s in _sources(kit: true)) {
      final hits = <String>[];
      for (var i = 0; i < s.value.length; i++) {
        for (final _ in _fixedLightRole.allMatches(s.value[i])) {
          hits.add('${s.key}:${i + 1}  ${s.value[i].trim()}');
        }
      }
      final ceiling = _lightColumn[s.key]?.count ?? 0;
      if (hits.length > ceiling) over.add('${s.key}: ${hits.length} > $ceiling\n  ${hits.take(6).join('\n  ')}');
    }
    expect(ArchScope.fromEnvironment().mine(over), isEmpty,
        reason: 'PanelColors.of(Brightness.light) paints the light column in the dark look too: a white card on a dark page. Use the roles of the look '
            '(AppRole.surface, textPrimary ...). If the screen needs a light plate on purpose (a logo drawn for a white ground), add the file to _lightColumn '
            'with the reason:\n${over.join('\n')}');
  });

  test('a warm role is not read off a name the palette in force is kept under', () {
    final over = <String>[];
    for (final s in _sources(kit: true)) {
      final names = {
        for (final line in s.value)
          for (final m in _heldAs.allMatches(line)) m.group(1)!,
      };
      if (names.isEmpty) continue;
      final read = RegExp(r'\b(?:' + names.map(RegExp.escape).join('|') + r')\.(?:gold|goldDeep|amber|amberDeep|orange|orangeDeep)\b');
      for (var i = 0; i < s.value.length; i++) {
        if (read.hasMatch(s.value[i])) over.add('${s.key}:${i + 1}  ${s.value[i].trim()}');
      }
    }
    expect(ArchScope.fromEnvironment().mine(over), isEmpty,
        reason: '`final r = ColorManager.role; r.gold` is a warm read no line of the registry shows. Read it as AppRole.gold (counted by the scan above, '
            'and by the row of the file), or as ColorManager.role.gold on the spot:\n${over.join('\n')}');
  });

  test('every row of _lightColumn says why', () {
    final silent = [
      for (final e in _lightColumn.entries)
        if (e.value.count <= 0 || e.value.why.trim().length < 12) e.key,
    ];
    expect(silent, isEmpty, reason: 'a row has at least one read and the reason for it:\n${silent.join('\n')}');
  });

  test('the tables name files that exist', tags: 'look-ratchet', () {
    // a row of a feature that is not installed (a buyer's copy has only some) names nothing to check; a row of an installed feature
    // whose file is gone still fails
    final missing = _missingRows([..._media, ..._debt.keys, ..._warm.keys, ..._lightColumn.keys]);
    expect(ArchScope.fromEnvironment().mine(missing), isEmpty, reason: 'a renamed file drops out of the guard silently: update _media / _debt / _warm / _lightColumn');
  });

  group('a row and the version of its feature that is installed', () {
    const folder = 'features/room_backgrounds';
    List<String> missing(Set<String> tree) => _missingRows([_roomStorePage], exists: tree.contains);

    test('the older version, from before the file: nothing to check', () {
      expect(missing({folder, _olderVersionHas[_roomStorePage]!}), isEmpty);
    });

    test('the version that has the file, and no feature at all: nothing missing', () {
      expect(missing({folder, _roomStorePage}), isEmpty);
      expect(missing({}), isEmpty);
    });

    test('the file renamed or moved in a later version still fails', () {
      expect(missing({folder, '$folder/presentation/view/store_page.dart'}), [_roomStorePage]);
    });
  });
}
