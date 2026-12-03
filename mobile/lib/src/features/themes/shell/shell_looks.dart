import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/constants/string_manager.dart';
import 'package:general/src/features/layout/layout_looks.dart';
import 'package:general/src/features/themes/shell/audio_social_tabs.dart';

/// The `keep_alive` look of `layout.shell`: every tab the user opened stays mounted, and the games tab is left out of the bar (the themed
/// looks reach games by their own floating button). Drawn by the layout, registered by this feature, which knows the tab. Idempotent.
/// The shell look of the bars whose home is the voice rooms: that tab is called the party ("حفلة"); the live broadcasts are a tab of their own, which the live feature puts in the bar by itself.
const String shellParty = 'party';

void registerShellLooks() {
  lookRegistry.register(const LookRegistration<LayoutShellLook>(
    point: layoutShellPoint,
    look: shellKeepAlive,
    value: LayoutShellLook(keepAlive: true, hiddenTabs: {'games'}),
  ));
  // `party`: the default bar with the rooms tab named the party (the live is its own tab, put there by the live feature: this look hides nothing of it).
  lookRegistry.register(LookRegistration<LayoutShellLook>(
    point: layoutShellPoint,
    look: shellParty,
    value: LayoutShellLook(keepAlive: true, hiddenTabs: {'games'}, tabLabels: {'home': partyTabKey}),
  ));
  // `audio_social`: the bar is Home / Audio / Chat / Moments / Reels / Me, every one an icon. Audio (the voice rooms as a list) is made here;
  // chat, moments and reels keep their own bar tabs.
  lookRegistry.register(LookRegistration<LayoutShellLook>(
    point: layoutShellPoint,
    look: shellAudioSocial,
    // Home is the live page here (Mico and Tego: follow and trending are broadcasts) and Audio is the party: the live tab the live feature registers would show the broadcasts twice, so this look leaves it out
    value: LayoutShellLook(keepAlive: true, hiddenTabs: {'games', 'live'}, extraTabs: [audioNavTab], tabIcons: audioSocialTabIcons, tabLabels: {'home': StringManager.home}, hidesNewChatButton: true),
  ));
}
