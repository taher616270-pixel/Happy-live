import 'package:flutter/material.dart';

import '../theme/app_themes.dart';
import '../theme/theme_nav_art.dart';

/// The bottom bar in the look the active theme picked for
/// `layout.bottom_bar` (themes 1.18.5): كلاسيكي, أيقونات فقط, مدمج,
/// عائم بزر وسط, ميكو, Naddy Star, V-One — with each theme's own tab
/// pictures and the bar colours of its palette. The rooms tab is named
/// «حفلة» while the shell look is party / audio_social. An uploaded
/// navbar file (ملف الشريط السفلي) is drawn behind the bar, cover.
class CustomBottomNav extends StatelessWidget {
  const CustomBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
    this.onLiveTap,
    this.badgeCounts = const {},
  });

  final int currentIndex;
  final ValueChanged<int> onTap;
  final VoidCallback? onLiveTap;
  final Map<int, int> badgeCounts;

  static const items = <(int, IconData, String)>[
    (0, Icons.home_rounded, 'الرئيسية'),
    (1, Icons.mic_rounded, 'حفلة'),
    (2, Icons.camera_alt_rounded, 'اللحظات'),
    (3, Icons.chat_bubble_rounded, 'الرسائل'),
    (4, Icons.person_rounded, 'أنا'),
  ];

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<Map<String, String>>(
      valueListenable: HL.looks,
      builder: (context, looks, _) {
        final look = looks['layout.bottom_bar'] ?? 'classic';
        final shell = looks['layout.shell'] ?? 'classic';
        final bottomInset = MediaQuery.of(context).padding.bottom;
        final floating = look == 'floating';
        final compact = look == 'compact';
        // layout.shell (themes 1.18.5): party names the rooms tab
        // «حفلة» and keeps opened tabs alive; audio_social (ميكو) is
        // Home / Audio / Chat / Moments / Reels / Me, every one an
        // icon — here: الرئيسية، حفلة، الرسائل، اللحظات، أنا.
        final audioSocial = shell == 'audio_social';
        if (look == 'classic') {
          // شريط صورة طاهر: حفلة/مباشر/اللحظات/فيديوهات/دردشة/أنا
          // بأيقونات ملونة وشارة حمراء عند وجود عدد حقيقي.
          final photoItems = <(int, IconData, String, Color)>[
            (1, Icons.mic_rounded, 'حفلة', const Color(0xFF7C3AED)),
            (-1, Icons.videocam_rounded, 'مباشر', const Color(0xFFEC4899)),
            (2, Icons.camera_alt_rounded, 'اللحظات', const Color(0xFFF59E0B)),
            (0, Icons.play_circle_fill_rounded, 'فيديوهات', const Color(0xFF06B6D4)),
            (3, Icons.chat_bubble_rounded, 'دردشة', const Color(0xFF22C55E)),
            (4, Icons.person_rounded, 'أنا', const Color(0xFF3B82F6)),
          ];
          // شريط الصورة أبيض في الفاتح؛ لون شريط ثيم البروفايل
          // البنفسجي لا يلوّنه.
          final classicLight =
              HSLColor.fromColor(HL.background).lightness > 0.5;
          return Container(
            width: double.infinity,
            padding: EdgeInsets.fromLTRB(4, 6, 4, 6 + bottomInset),
            decoration: BoxDecoration(
              color: classicLight ? Colors.white : HL.navBackground,
              border: Border(top: BorderSide(color: HL.border)),
              image: HL.navbarImage == null
                  ? null
                  : DecorationImage(image: NetworkImage(HL.navbarImage!), fit: BoxFit.cover),
            ),
            child: Row(children: [
              for (final item in photoItems)
                Expanded(child: _photoItem(item.$1, item.$2, item.$3, item.$4)),
            ]),
          );
        }
        final ordered = audioSocial
            ? [items[0], items[1], items[3], items[2], items[4]]
            : items;
        final bar = Container(
          width: double.infinity,
          margin: floating ? const EdgeInsets.fromLTRB(16, 0, 16, 10) : EdgeInsets.zero,
          padding: EdgeInsets.fromLTRB(8, compact ? 4 : 8, 8,
              (compact ? 4 : 8) + (floating ? 0 : bottomInset)),
          decoration: BoxDecoration(
            color: HL.navBackground,
            borderRadius: floating
                ? BorderRadius.circular(28)
                : const BorderRadius.vertical(top: Radius.circular(20)),
            border: Border(top: BorderSide(color: HL.border)),
            boxShadow: [
              BoxShadow(color: HL.text.withOpacity(0.08), blurRadius: 18, offset: const Offset(0, -4)),
            ],
            image: HL.navbarImage == null
                ? null
                : DecorationImage(image: NetworkImage(HL.navbarImage!), fit: BoxFit.cover),
          ),
          child: Row(
            children: [
              for (final item in ordered)
                Expanded(
                    child: _item(item.$1, item.$2,
                        _label(item.$1, item.$3, shell), look,
                        iconsOnly: audioSocial)),
            ],
          ),
        );
        return bar;
      },
    );
  }

  Widget _photoItem(int index, IconData icon, String label, Color color) {
    final active = currentIndex == index;
    final badge = badgeCounts[index] ?? 0;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        if (index == -1) {
          onLiveTap?.call();
        } else if (index != currentIndex) {
          onTap(index);
        }
      },
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        Stack(clipBehavior: Clip.none, children: [
          Icon(icon, size: 26, color: active ? color : color.withOpacity(0.75)),
          if (badge > 0)
            PositionedDirectional(
              end: -8, top: -4,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
                decoration: BoxDecoration(
                    color: const Color(0xFFEF4444),
                    borderRadius: BorderRadius.circular(999)),
                child: Text(badge > 99 ? '99+' : '$badge',
                    style: const TextStyle(color: Colors.white, fontSize: 9, fontWeight: FontWeight.w800)),
              ),
            ),
        ]),
        const SizedBox(height: 2),
        FittedBox(
          fit: BoxFit.scaleDown,
          child: Text(label,
              maxLines: 1,
              style: TextStyle(
                  // نص الشريط الأبيض داكن كما في الصورة، لا أصفر/أبيض
                  // باليتة البروفايل.
                  color: HSLColor.fromColor(HL.background).lightness > 0.5
                      ? (active ? color : const Color(0xFF374151))
                      : (active ? HL.navActive : HL.navInactive),
                  fontSize: 11,
                  fontWeight: active ? FontWeight.w800 : FontWeight.w600)),
        ),
      ]),
    );
  }

  String _label(int index, String label, String shell) {
    // The voice rooms tab is «حفلة» in every look (voice rooms 1.5.201 /
    // themes 1.18.5: partyTabKey), never «الغرف الصوتية».
    return label;
  }

  Widget _item(int index, IconData icon, String label, String look,
      {bool iconsOnly = false}) {
    final active = currentIndex == index;
    final color = active ? HL.navActive : HL.navInactive;
    iconsOnly = iconsOnly || look == 'icons_only';
    final center = look == 'floating' && index == 2;
    final Widget picture;
    if (look == 'nuo' || look == 'snapy' || look == 'mico') {
      picture = ThemeNavIcon(
        look: look, tab: index, active: active,
        color: color, haloColor: HL.primary,
        size: look == 'mico' ? 28.5 : 30,
      );
    } else if (center) {
      picture = Container(
        width: 46, height: 46,
        decoration: BoxDecoration(shape: BoxShape.circle, color: HL.primary),
        child: Icon(icon, size: 25, color: HL.onPrimary),
      );
    } else {
      picture = Icon(icon, size: 25, color: color);
    }
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () {
        if (index != currentIndex) onTap(index);
      },
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        curve: Curves.easeOutCubic,
        margin: const EdgeInsets.symmetric(horizontal: 2),
        padding: EdgeInsets.symmetric(horizontal: 2, vertical: look == 'compact' ? 4 : 7),
        decoration: BoxDecoration(
          color: active && look != 'nuo' && look != 'snapy'
              ? HL.navActive.withOpacity(0.1)
              : Colors.transparent,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            picture,
            if (!iconsOnly) ...[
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
          ],
        ),
      ),
    );
  }
}
