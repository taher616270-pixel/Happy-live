import 'package:flutter/material.dart';
import 'tgparty_skin.dart';

/// TGParty's original five-tab navigation artwork, rendered from the source
/// repository so the web build uses the same images without changing auth/API.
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
    _TgPartyNavItem(
      'اللحظات',
      image: 'https://raw.githubusercontent.com/taher616270-pixel/TGParty/20ebc44d6bcda0b17239b4eb81efc85380fa8e3d/assembled/mobile/lib/src/features/moment/assets/icons/moment.webp',
    ),
    _TgPartyNavItem(
      'البث',
      image: 'https://raw.githubusercontent.com/taher616270-pixel/TGParty/20ebc44d6bcda0b17239b4eb81efc85380fa8e3d/assembled/mobile/lib/src/features/live/assets/icons/start_live_broadcast.webp',
    ),
    _TgPartyNavItem(
      'الرسائل',
      image: 'https://raw.githubusercontent.com/taher616270-pixel/TGParty/20ebc44d6bcda0b17239b4eb81efc85380fa8e3d/assembled/mobile/lib/src/features/chats/assets/icons/chats.webp',
    ),
    _TgPartyNavItem(
      'ملفي',
      image: 'https://raw.githubusercontent.com/taher616270-pixel/TGParty/20ebc44d6bcda0b17239b4eb81efc85380fa8e3d/assembled/mobile/lib/src/features/layout/assets/icons/profile.webp',
    ),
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
                  icon: _buildIcon(item, active: false),
                  activeIcon: _buildIcon(item, active: true),
                  label: item.label,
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

  static Widget _buildIcon(_TgPartyNavItem item, {required bool active}) {
    final size = active ? 30.0 : 28.5;
    if (item.image != null) {
      return Opacity(
        opacity: active ? 1 : 0.65,
        child: Transform.scale(
          scale: active ? 1.05 : 0.95,
          child: Image.network(
            item.image!,
            width: size,
            height: size,
            fit: BoxFit.contain,
            errorBuilder: (_, __, ___) => Icon(
              item.fallbackIcon,
              size: size,
              color: active ? TgPartyPalette.accent : TgPartyPalette.muted,
            ),
          ),
        ),
      );
    }
    return Icon(
      item.fallbackIcon,
      size: size,
      color: active ? TgPartyPalette.accent : TgPartyPalette.muted,
    );
  }
}

class _TgPartyNavItem {
  const _TgPartyNavItem(this.label, {this.image, this.icon})
      : fallbackIcon = icon ?? Icons.circle_outlined;

  final String label;
  final String? image;
  final IconData? icon;
  final IconData fallbackIcon;
}
