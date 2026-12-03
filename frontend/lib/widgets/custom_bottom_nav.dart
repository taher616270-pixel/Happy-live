import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'tgparty_skin.dart';

/// Five TGParty-inspired bottom navigation looks, all connected to Happy Live's
/// existing five destinations. Long-press the bar to switch its appearance.
class CustomBottomNav extends StatefulWidget {
  const CustomBottomNav({
    super.key,
    required this.currentIndex,
    required this.onTap,
  });

  final int currentIndex;
  final ValueChanged<int> onTap;

  @override
  State<CustomBottomNav> createState() => _CustomBottomNavState();
}

enum TgPartyBarLook { classic, floating, compact, mico, palette }

class _CustomBottomNavState extends State<CustomBottomNav> {
  static const _preferenceKey = 'happy_live_tgparty_bottom_bar_look';
  TgPartyBarLook _look = TgPartyBarLook.classic;

  static const _items = <_NavItem>[
    _NavItem('الغرف', Icons.home_rounded),
    _NavItem('البث قريباً', Icons.live_tv_rounded),
    _NavItem('اللحظات', Icons.auto_awesome_rounded),
    _NavItem('المحادثات', Icons.chat_bubble_rounded),
    _NavItem('أنا', Icons.person_rounded),
  ];

  @override
  void initState() {
    super.initState();
    _loadLook();
  }

  Future<void> _loadLook() async {
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString(_preferenceKey);
    final look = TgPartyBarLook.values.firstWhere(
      (e) => e.name == saved,
      orElse: () => TgPartyBarLook.classic,
    );
    if (mounted && saved != null) setState(() => _look = look);
  }

  Future<void> _chooseLook() async {
    final selected = await showModalBottomSheet<TgPartyBarLook>(
      context: context,
      backgroundColor: TgPartyPalette.backgroundRaised,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (context) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(18, 18, 18, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text('تصميم شريط التنقل',
                  style: TextStyle(color: TgPartyPalette.text, fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: 12),
              for (final look in TgPartyBarLook.values)
                ListTile(
                  dense: true,
                  leading: Icon(_lookIcon(look), color: _look == look ? TgPartyPalette.accent : TgPartyPalette.muted),
                  title: Text(_lookName(look), style: const TextStyle(color: TgPartyPalette.text)),
                  trailing: _look == look ? const Icon(Icons.check_circle, color: TgPartyPalette.accent) : null,
                  onTap: () => Navigator.pop(context, look),
                ),
              const SizedBox(height: 4),
              const Text('اضغط مطولاً على الشريط في أي وقت لتغيير التصميم.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: TgPartyPalette.muted, fontSize: 11)),
            ],
          ),
        ),
      ),
    );
    if (selected == null) return;
    setState(() => _look = selected);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_preferenceKey, selected.name);
  }

  static String _lookName(TgPartyBarLook look) => switch (look) {
    TgPartyBarLook.classic => 'Classic — كلاسيكي',
    TgPartyBarLook.floating => 'Floating — عائم',
    TgPartyBarLook.compact => 'Compact — مضغوط',
    TgPartyBarLook.mico => 'Mico — ميكو',
    TgPartyBarLook.palette => 'Palette — باليت',
  };

  static IconData _lookIcon(TgPartyBarLook look) => switch (look) {
    TgPartyBarLook.classic => Icons.view_agenda_rounded,
    TgPartyBarLook.floating => Icons.bubble_chart_rounded,
    TgPartyBarLook.compact => Icons.view_compact_rounded,
    TgPartyBarLook.mico => Icons.smart_button_rounded,
    TgPartyBarLook.palette => Icons.palette_outlined,
  };

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onLongPress: _chooseLook,
      child: switch (_look) {
        TgPartyBarLook.classic => _classic(context),
        TgPartyBarLook.floating => _floating(context),
        TgPartyBarLook.compact => _compact(context),
        TgPartyBarLook.mico => _mico(context),
        TgPartyBarLook.palette => _palette(context),
      },
    );
  }

  Widget _classic(BuildContext context) {
    return _safeBar(
      context,
      child: BottomNavigationBar(
        items: [
          for (var i = 0; i < _items.length; i++)
            BottomNavigationBarItem(
              icon: _icon(i, active: false),
              activeIcon: _icon(i, active: true),
              label: _items[i].label,
            ),
        ],
        currentIndex: widget.currentIndex.clamp(0, _items.length - 1),
        type: BottomNavigationBarType.fixed,
        onTap: widget.onTap,
        elevation: 0,
        backgroundColor: Colors.transparent,
        selectedItemColor: TgPartyPalette.accent,
        unselectedItemColor: TgPartyPalette.muted,
        selectedLabelStyle: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700),
        unselectedLabelStyle: const TextStyle(fontSize: 11, fontWeight: FontWeight.w500),
        showSelectedLabels: true,
        showUnselectedLabels: true,
      ),
    );
  }

  Widget _floating(BuildContext context) {
    const raisedIndex = 2;
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 0, 14, 8),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 82,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Positioned(
                left: 0, right: 0, bottom: 0,
                child: Container(
                  height: 64,
                  decoration: BoxDecoration(
                    color: TgPartyPalette.surface.withValues(alpha: .97),
                    borderRadius: BorderRadius.circular(32),
                    border: Border.all(color: TgPartyPalette.border),
                    boxShadow: const [BoxShadow(color: Color(0x55000000), blurRadius: 18, offset: Offset(0, 7))],
                  ),
                  child: Row(
                    children: [
                      for (var i = 0; i < _items.length; i++)
                        if (i == raisedIndex)
                          const Expanded(child: SizedBox.shrink())
                        else
                          Expanded(child: _floatingItem(i)),
                    ],
                  ),
                ),
              ),
              Positioned(
                top: 0, left: 0, right: 0,
                child: Center(
                  child: GestureDetector(
                    onTap: () => widget.onTap(raisedIndex),
                    child: Container(
                      width: 54, height: 54,
                      decoration: BoxDecoration(
                        gradient: TgPartyPalette.accentGradient,
                        shape: BoxShape.circle,
                        border: Border.all(color: TgPartyPalette.background, width: 3),
                        boxShadow: const [BoxShadow(color: Color(0x668B5CF6), blurRadius: 14, offset: Offset(0, 5))],
                      ),
                      child: Icon(_items[raisedIndex].icon, color: Colors.white, size: 25),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _floatingItem(int index) => GestureDetector(
    behavior: HitTestBehavior.opaque,
    onTap: () => widget.onTap(index),
    child: Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        _icon(index, active: widget.currentIndex == index, size: 23),
        const SizedBox(height: 3),
        Text(_items[index].label, maxLines: 1, overflow: TextOverflow.ellipsis,
          style: TextStyle(fontSize: 9, color: widget.currentIndex == index ? TgPartyPalette.accent : TgPartyPalette.muted)),
      ],
    ),
  );

  Widget _compact(BuildContext context) {
    return Container(
      height: 65,
      decoration: const BoxDecoration(
        color: TgPartyPalette.surface,
        border: Border(top: BorderSide(color: TgPartyPalette.border, width: .5)),
      ),
      child: SafeArea(
        top: false,
        child: Row(children: [
          for (var i = 0; i < _items.length; i++)
            Expanded(
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => widget.onTap(i),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    _icon(i, active: widget.currentIndex == i, size: 24),
                    const SizedBox(height: 2),
                    Text(_items[i].label, maxLines: 1, overflow: TextOverflow.ellipsis,
                      style: TextStyle(fontSize: 9, color: widget.currentIndex == i ? TgPartyPalette.accent : TgPartyPalette.muted,
                        fontWeight: widget.currentIndex == i ? FontWeight.w600 : FontWeight.w400)),
                  ],
                ),
              ),
            ),
        ]),
      ),
    );
  }

  Widget _mico(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: TgPartyPalette.surface,
        boxShadow: const [BoxShadow(color: Color(0x18000000), blurRadius: 14, offset: Offset(0, -4))],
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 62,
          child: Row(children: [
            for (var i = 0; i < _items.length; i++)
              Expanded(
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: () => widget.onTap(i),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      if (i == 2)
                        Container(
                          width: 44, height: 30,
                          decoration: BoxDecoration(
                            gradient: TgPartyPalette.accentGradient,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Icon(widget.currentIndex == i ? Icons.add : _items[i].icon, color: Colors.white, size: 19),
                        )
                      else
                        _icon(i, active: widget.currentIndex == i, size: 23),
                      const SizedBox(height: 3),
                      Text(_items[i].label, maxLines: 1, overflow: TextOverflow.ellipsis,
                        style: TextStyle(fontSize: 9, color: widget.currentIndex == i ? TgPartyPalette.text : TgPartyPalette.muted,
                          fontWeight: widget.currentIndex == i ? FontWeight.w700 : FontWeight.w400)),
                    ],
                  ),
                ),
              ),
          ]),
        ),
      ),
    );
  }

  Widget _palette(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: const Color(0xFF211A31),
        boxShadow: const [BoxShadow(color: Color(0x1A000000), blurRadius: 12, offset: Offset(0, -3))],
      ),
      child: SafeArea(
        top: false,
        child: SizedBox(
          height: 62,
          child: Row(children: [
            for (var i = 0; i < _items.length; i++)
              Expanded(
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: () => widget.onTap(i),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      _icon(i, active: widget.currentIndex == i, size: 28,
                        activeColor: const Color(0xFFFFD6EA), inactiveColor: const Color(0xFFB9A9D0)),
                      const SizedBox(height: 2),
                      Text(_items[i].label, maxLines: 1, overflow: TextOverflow.ellipsis,
                        style: TextStyle(fontSize: 10, color: widget.currentIndex == i
                          ? const Color(0xFFFFD6EA) : const Color(0xFFB9A9D0),
                          fontWeight: widget.currentIndex == i ? FontWeight.w700 : FontWeight.w500)),
                    ],
                  ),
                ),
              ),
          ]),
        ),
      ),
    );
  }

  Widget _safeBar(BuildContext context, {required Widget child}) {
    return Container(
      width: double.infinity,
      decoration: const BoxDecoration(
        color: TgPartyPalette.surface,
        border: Border(top: BorderSide(color: TgPartyPalette.border, width: .5)),
      ),
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom),
        child: MediaQuery.removePadding(context: context, removeBottom: true, child: child),
      ),
    );
  }

  Widget _icon(int index, {required bool active, double size = 28, Color? activeColor, Color? inactiveColor}) {
    final isComingSoon = index == 1;
    return Icon(
      _items[index].icon,
      size: size,
      color: isComingSoon
          ? TgPartyPalette.muted.withValues(alpha: .55)
          : active ? (activeColor ?? TgPartyPalette.accent) : (inactiveColor ?? TgPartyPalette.muted),
    );
  }
}

class _NavItem {
  const _NavItem(this.label, this.icon);
  final String label;
  final IconData icon;
}
