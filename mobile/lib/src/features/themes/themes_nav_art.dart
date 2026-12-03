import 'package:general/src/core/base/nav_tab_art.dart';
import 'package:general/src/features/themes/themes_assets.dart';

/// The pictures Naddy Star draws on its bar (`layout.bottom_bar` = `nuo`), by the id of the tab they stand for: Party is the rooms home, Discover the moments, Message the chat, Mine the
/// profile. Reels and games have none (Naddy Star has four tabs): they draw the icon every bar draws.
void registerThemeNavArt() {
  NavTabArt of(String name) => NavTabArt(active: ThemesAssets.naddyNav(name, active: true), inactive: ThemesAssets.naddyNav(name, active: false));
  NavTabArts.register('nuo', {
    'home': of('party'),
    'moment': of('discover'),
    'chat': of('message'),
    // Reels: Naddy Star's own picture of it, lit and idle. Without one the bar drew the reels tab's own icon, which is a "+" box while the tab is current.
    'reels': of('reels'),
    'profile': of('mine'),
  });
  // Snapy (`layout.bottom_bar` = `snapy`): a lit and an idle picture for five tabs; reels has none (it draws the icon every bar draws). Live is the home, Party the Audio tab, Dynamic the moments, Msg the chat, Me the profile.
  NavTabArt lit(String name) => NavTabArt(active: ThemesAssets.snapyNav(name), inactive: ThemesAssets.snapyNav(name, active: false));
  NavTabArts.register('snapy', {
    // the rooms tab is the party and the live is a tab of its own (the live icon of the customer's files): the picture follows the page, not the order of the files
    'home': lit('party'),
    'live': lit('live'),
    'audio': lit('party'),
    'moment': lit('dynamic'),
    'reels': lit('reels'),
    'chat': lit('msg'),
    'profile': lit('me'),
  });
}
