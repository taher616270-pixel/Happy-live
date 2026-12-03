import 'package:flutter/material.dart';
import 'tgparty_skin.dart';

/// Five primary destinations, ordered to mirror TGParty's classic navigation.
/// The destination pages and authenticated operations remain Happy Live-owned.
class CustomBottomNav extends StatelessWidget {
  const CustomBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
  });

  final int currentIndex;
  final ValueChanged<int> onTap;

  static const items = <(IconData, String)>[
    (Icons.home_rounded, 'الغرف'),
    (Icons.auto_awesome_mosaic_rounded, 'اللحظات'),
    (Icons.videocam_rounded, 'مقاطع'),
    (Icons.chat_bubble_rounded, 'الرسائل'),
    (Icons.person_rounded, 'ملفي'),
  ];

  @override
  Widget build(BuildContext context) {
    final bottomInset = MediaQuery.paddingOf(context).bottom;
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: TgPartyPalette.surface,
        border: Border(
          top: BorderSide(
            width: 0.5,
            color: TgPartyPalette.border.withValues(alpha: .75),
          ),
        ),
      ),
      child: Padding(
        padding: EdgeInsets.only(bottom: bottomInset),
        child: MediaQuery.removePadding(
          context: context,
          removeBottom: true,
          child: BottomNavigationBar(
            items: [
              for (final item in items)
                BottomNavigationBarItem(
                  icon: Icon(item.$1, size: 25),
                  activeIcon: Icon(item.$1, size: 27),
                  label: item.$2,
                ),
            ],
            currentIndex: currentIndex.clamp(0, items.length - 1),
            type: BottomNavigationBarType.fixed,
            onTap: onTap,
            elevation: 0,
            backgroundColor: Colors.transparent,
            selectedItemColor: TgPartyPalette.accent,
            unselectedItemColor: TgPartyPalette.muted,
            selectedLabelStyle: const TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w700,
            ),
            unselectedLabelStyle: const TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w500,
            ),
            showSelectedLabels: true,
            showUnselectedLabels: true,
          ),
        ),
      ),
    );
  }
}
