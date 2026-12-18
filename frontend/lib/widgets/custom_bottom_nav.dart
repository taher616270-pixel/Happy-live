import 'package:flutter/material.dart';

import '../theme/app_themes.dart';

/// App Go 1.1.8 shell bar (classic look): white card frame, rounded top
/// corners, primary-coloured active tab — the source's nav_background /
/// nav_active / nav_inactive roles with the panel defaults
/// (card #FFFFFF, primary #047857, text #0B1020).
class CustomBottomNav extends StatelessWidget {
  const CustomBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
  });

  final int currentIndex;
  final ValueChanged<int> onTap;

  static const items = <(int, IconData, String)>[
    (0, Icons.home_rounded, 'الصفحة الرئيسية'),
    (1, Icons.mic_rounded, 'الغرف الصوتية'),
    (2, Icons.camera_alt_rounded, 'اللحظات'),
    (3, Icons.chat_bubble_rounded, 'الرسائل'),
    (4, Icons.person_rounded, 'أنا'),
  ];

  @override
  Widget build(BuildContext context) {
    final bottomInset = MediaQuery.of(context).padding.bottom;
    return Container(
      width: double.infinity,
      padding: EdgeInsets.fromLTRB(8, 8, 8, 8 + bottomInset),
      decoration: BoxDecoration(
        color: HL.navBackground,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(20)),
        border: Border(top: BorderSide(color: HL.border)),
        boxShadow: [
          BoxShadow(color: HL.text.withOpacity(0.08), blurRadius: 18, offset: const Offset(0, -4)),
        ],
      ),
      child: Row(
        children: [
          for (final item in items)
            Expanded(child: _item(item.$1, item.$2, item.$3)),
        ],
      ),
    );
  }

  Widget _item(int index, IconData icon, String label) {
    final active = currentIndex == index;
    final color = active ? HL.navActive : HL.navInactive;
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
          color: active ? HL.navActive.withOpacity(0.1) : Colors.transparent,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 25, color: color),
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
