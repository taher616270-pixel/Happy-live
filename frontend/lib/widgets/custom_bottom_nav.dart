import 'package:flutter/material.dart';
import '../theme/app_themes.dart';

Color get _gold => HL.c(0xFFF0A62B);
const _inactive = Color(0xFF7E7B93);
Color get _navBg => HL.c(0xFF0F0E17);
Color get _borderTop => HL.c(0xFF262436);

/// Persistent, controlled bottom navigation bar styled in TGParty dark & gold.
/// The parent page owns the single Scaffold, IndexedStack, and selected tab.
class CustomBottomNav extends StatelessWidget {
  const CustomBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
  });

  final int currentIndex;
  final ValueChanged<int> onTap;

  // Keep the existing five destinations, their indices, labels, and icons.
  static const items = <(int, IconData, String)>[
    (0, Icons.wifi_tethering_outlined, 'Happy Live'),
    (1, Icons.bed_outlined, 'غرفة'),
    (2, Icons.article_outlined, 'المنشورات'),
    (3, Icons.chat_bubble_outline_rounded, 'الرسائل'),
    (4, Icons.person_outline, 'الخاص بي'),
  ];

  @override
  Widget build(BuildContext context) => _buildNavigationBar(context);

  Widget _buildNavigationBar(BuildContext context) {
    final bottomInset = MediaQuery.of(context).padding.bottom;

    return SizedBox(
      width: double.infinity,
      child: Container(
        width: double.infinity,
        padding: EdgeInsets.fromLTRB(10, 6, 10, 6 + bottomInset),
        decoration: BoxDecoration(
          color: _navBg,
          border: Border(
            top: BorderSide(color: _borderTop, width: 1.0),
          ),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withOpacity(0.45),
              blurRadius: 16,
              offset: const Offset(0, -4),
            ),
          ],
        ),
        child: Row(
          mainAxisSize: MainAxisSize.max,
          children: [
            for (final item in items)
              Expanded(
                child: _buildItem(
                  index: item.$1,
                  icon: item.$2,
                  label: item.$3,
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildItem({
    required int index,
    required IconData icon,
    required String label,
  }) {
    final active = currentIndex == index;
    final color = active ? _gold : _inactive;

    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        if (index != currentIndex) onTap(index);
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        curve: Curves.easeOutCubic,
        margin: const EdgeInsets.symmetric(horizontal: 2),
        padding: const EdgeInsets.symmetric(horizontal: 2, vertical: 7),
        decoration: BoxDecoration(
          color: active ? HL.c(0x26F0A62B) : Colors.transparent,
          borderRadius: BorderRadius.circular(22),
          border: active
              ? Border.all(color: HL.c(0x55F0A62B), width: 1.0)
              : Border.all(color: Colors.transparent, width: 1.0),
          boxShadow: active
              ? [
                  BoxShadow(
                    color: HL.c(0x28F0A62B),
                    blurRadius: 10,
                    spreadRadius: 0.5,
                  ),
                ]
              : null,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              icon,
              size: active ? 26 : 25,
              color: color,
            ),
            const SizedBox(height: 3),
            Flexible(
              child: FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  label,
                  maxLines: 1,
                  softWrap: false,
                  style: TextStyle(
                    color: color,
                    fontSize: 12,
                    fontWeight: active ? FontWeight.w800 : FontWeight.w600,
                    letterSpacing: active ? 0.2 : 0,
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
