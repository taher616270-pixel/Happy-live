import 'dart:ui';

import 'package:flutter/material.dart';
import 'tgparty_skin.dart';

/// TGParty-style floating navigation, retaining Happy Live's five destinations
/// and the exact tab indices expected by the existing app shell.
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
    final bottom = MediaQuery.paddingOf(context).bottom;
    return SizedBox(
      height: 88 + bottom,
      child: Stack(
        clipBehavior: Clip.none,
        alignment: Alignment.topCenter,
        children: [
          Positioned(
            left: 12,
            right: 12,
            top: 18,
            bottom: bottom > 0 ? bottom : 8,
            child: ClipRRect(
              borderRadius: BorderRadius.circular(30),
              child: BackdropFilter(
                filter: ImageFilter.blur(sigmaX: 18, sigmaY: 18),
                child: Container(
                  decoration: BoxDecoration(
                    color: const Color(0xE8171422),
                    borderRadius: BorderRadius.circular(30),
                    border: Border.all(color: Colors.white.withValues(alpha: .10)),
                    boxShadow: const [
                      BoxShadow(
                        color: Color(0x55000000),
                        blurRadius: 22,
                        offset: Offset(0, 8),
                      ),
                    ],
                  ),
                  child: Row(
                    children: [
                      for (var i = 0; i < 2; i++)
                        Expanded(child: _item(items[i], i)),
                      const Expanded(child: SizedBox()),
                      for (var i = 3; i < items.length; i++)
                        Expanded(child: _item(items[i], i)),
                    ],
                  ),
                ),
              ),
            ),
          ),
          Positioned(
            top: 0,
            child: _centerItem(items[2]),
          ),
        ],
      ),
    );
  }

  Widget _item((int, IconData, String) item, int index) {
    final selected = currentIndex == index;
    return Semantics(
      button: true,
      selected: selected,
      label: item.$3,
      child: InkWell(
        onTap: () {
          if (!selected) onTap(index);
        },
        child: SizedBox.expand(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              AnimatedContainer(
                duration: const Duration(milliseconds: 220),
                curve: Curves.easeOutCubic,
                padding: const EdgeInsets.all(7),
                decoration: BoxDecoration(
                  color: selected
                      ? TgPartyPalette.accent.withValues(alpha: .16)
                      : Colors.transparent,
                  borderRadius: BorderRadius.circular(15),
                ),
                child: Icon(
                  item.$2,
                  size: 21,
                  color: selected
                      ? TgPartyPalette.accent
                      : TgPartyPalette.muted,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                item.$3,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  color: selected
                      ? TgPartyPalette.text
                      : TgPartyPalette.muted,
                  fontSize: 9.5,
                  fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _centerItem((int, IconData, String) item) {
    final selected = currentIndex == item.$1;
    return Semantics(
      button: true,
      selected: selected,
      label: item.$3,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () {
          if (!selected) onTap(item.$1);
        },
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 240),
          curve: Curves.easeOutBack,
          width: selected ? 62 : 56,
          height: selected ? 62 : 56,
          decoration: BoxDecoration(
            gradient: TgPartyPalette.accentGradient,
            shape: BoxShape.circle,
            border: Border.all(
              color: TgPartyPalette.background,
              width: 4,
            ),
            boxShadow: [
              BoxShadow(
                color: TgPartyPalette.accent.withValues(alpha: .38),
                blurRadius: 18,
                offset: const Offset(0, 6),
              ),
            ],
          ),
          child: Icon(
            item.$2,
            color: Colors.white,
            size: selected ? 27 : 25,
          ),
        ),
      ),
    );
  }
}
