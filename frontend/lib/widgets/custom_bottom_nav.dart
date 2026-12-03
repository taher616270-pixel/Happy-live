import 'package:flutter/material.dart';
import 'tgparty_skin.dart';

/// Five destination tabs in TGParty order, adapted to Happy Live screens.
class CustomBottomNav extends StatelessWidget {
  const CustomBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
  });

  final int currentIndex;
  final ValueChanged<int> onTap;

  static const items = <_TgPartyNavItem>[
    _TgPartyNavItem('الغرف', icon: Icons.home_rounded),
    _TgPartyNavItem('البث قريباً', icon: Icons.live_tv_rounded),
    _TgPartyNavItem('اللحظات', icon: Icons.auto_awesome_rounded),
    _TgPartyNavItem('المحادثات', icon: Icons.chat_bubble_rounded),
    _TgPartyNavItem('أنا', icon: Icons.person_rounded),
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
              for (var index = 0; index < items.length; index++)
                BottomNavigationBarItem(
                  icon: _buildIcon(items[index], active: false, enabled: index != 1),
                  activeIcon: _buildIcon(items[index], active: true, enabled: index != 1),
                  label: items[index].label,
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

  static Widget _buildIcon(
    _TgPartyNavItem item, {
    required bool active,
    required bool enabled,
  }) {
    final size = active ? 30.0 : 28.5;
    return Icon(
      item.icon,
      size: size,
      color: !enabled
          ? TgPartyPalette.muted.withValues(alpha: .55)
          : active
              ? TgPartyPalette.accent
              : TgPartyPalette.muted,
    );
  }
}

class _TgPartyNavItem {
  const _TgPartyNavItem(this.label, {required this.icon});

  final String label;
  final IconData icon;
}
