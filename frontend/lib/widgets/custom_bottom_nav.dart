import 'package:flutter/material.dart';
import 'tgparty_skin.dart';

/// TGParty classic bottom navigation, adapted to Happy Live's existing five
/// destinations. Destination indices and callbacks remain owned by Happy Live.
class CustomBottomNav extends StatelessWidget {
  const CustomBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
  });

  final int currentIndex;
  final ValueChanged<int> onTap;

  static const items = <(int, IconData, String)>[
    (0, Icons.wifi_tethering_rounded, 'Happy Live'),
    (1, Icons.meeting_room_rounded, 'الغرف'),
    (2, Icons.grid_view_rounded, 'المنشورات'),
    (3, Icons.chat_bubble_rounded, 'الرسائل'),
    (4, Icons.person_rounded, 'حسابي'),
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
                  icon: Icon(item.$2),
                  activeIcon: Icon(item.$2),
                  label: item.$3,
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
