import 'dart:convert';
import '../widgets/centered_notification.dart';
import 'package:flutter/material.dart';
import 'package:happy_live/widgets/happy_network_image.dart';
import 'package:http/http.dart' as http;
import 'package:flutter/services.dart';
import '../theme/app_themes.dart';

Color get _ink => HL.c(0xFF1E2233);
const _grey = Color(0xFF9A98AD);
const _red = Color(0xFFE53E4D);

// يحتفظ هذا الموديل بالتوافق مع تحميل بيانات الحساب الحالي.
class ProfileData {
  final String displayName;
  final String userId;
  final String? photoUrl;
  final bool isMale;
  final int viewersCount;
  final int offersCount;
  final String vipText;
  final String mineText;
  final String nobleText;
  final int unreadMessages;

  const ProfileData({
    this.displayName = '',
    required this.userId,
    this.photoUrl,
    this.isMale = true,
    this.viewersCount = 0,
    this.offersCount = 0,
    this.vipText = 'ليس VIP بعد',
    this.mineText = 'غير مشغل',
    this.nobleText = 'لست نوبل بعد',
    this.unreadMessages = 0,
  });

  factory ProfileData.fromJson(Map<String, dynamic> j) {
    int toInt(dynamic v) => v is num ? v.toInt() : int.tryParse('$v') ?? 0;
    return ProfileData(
      displayName: '${j['name'] ?? j['display_name'] ?? ''}',
      userId:
          '${j['happy_id'] ?? j['gabo_id'] ?? j['id'] ?? j['user_id'] ?? ''}',
      photoUrl: (j['avatar'] ?? j['photo_url']) as String?,
      isMale: (j['gender'] ?? 'male') != 'female',
      viewersCount: toInt(j['viewers_count']),
      offersCount: toInt(j['offers_count']),
      vipText: (j['vip_text'] as String?) ?? 'ليس VIP بعد',
      mineText: (j['mine_text'] as String?) ?? 'غير مشغل',
      nobleText: (j['noble_text'] as String?) ?? 'لست نوبل بعد',
      unreadMessages: toInt(j['unread_messages']),
    );
  }
}

// واجهة التوافق مع الصفحة المستدعاة من main.dart.
class HappyProfilePage extends StatelessWidget {
  const HappyProfilePage({
    super.key,
    required this.name,
    required this.email,
    required this.userId,
    required this.initial,
    required this.onLogout,
    required this.onSoon,
    required this.onEdit,
    this.onWallet,
    this.photoUrl,
    this.bio = '',
    this.balance = 0,
  });

  final String name;
  final String email;
  final String userId;
  final String initial;
  final VoidCallback onLogout;
  final ValueChanged<String> onSoon;
  final VoidCallback onEdit;
  final VoidCallback? onWallet;
  final String? photoUrl;
  final String bio;
  final int balance;

  @override
  Widget build(BuildContext context) {
    return ProfilePage(
      data: ProfileData(displayName: name, userId: userId, photoUrl: photoUrl),
      balance: balance,
      onEdit: onEdit,
      onPrestige: () => onSoon('برستيج'),
      onSvip: () => onSoon('SVIP'),
      onAgency: () => onSoon('الوكالة'),
      onMedals: () => onSoon('الأوسمة'),
      onLevel: () => onSoon('المستوى'),
      onStore: () => onSoon('المتجر'),
      onWallet: onWallet ?? () => onSoon('المحفظة'),
      onTasks: () => onSoon('مركز المهام'),
      onSettings: () {
        Navigator.of(context).push(
          PageRouteBuilder<void>(
            opaque: true,
            pageBuilder: (_, __, ___) =>
                _ProfileSettingsPage(onLogout: onLogout),
            transitionDuration: const Duration(milliseconds: 320),
            reverseTransitionDuration: const Duration(milliseconds: 280),
            transitionsBuilder: (_, animation, __, child) {
              final slide = Tween<Offset>(
                begin: const Offset(-1, 0),
                end: Offset.zero,
              ).chain(CurveTween(curve: Curves.easeOutCubic));
              return SlideTransition(
                  position: animation.drive(slide), child: child);
            },
          ),
        );
      },
    );
  }
}

class ProfilePage extends StatelessWidget {
  final ProfileData data;
  final int followers, likes, visitors;
  final int followersBadge, visitorsBadge;
  final int balance;
  final VoidCallback? onBack,
      onSvip,
      onPrestige,
      onAgency,
      onMedals,
      onLevel,
      onStore,
      onWallet,
      onTasks,
      onSettings,
      onEdit;

  const ProfilePage({
    super.key,
    this.data = const ProfileData(userId: ''),
    this.followers = 0,
    this.likes = 0,
    this.visitors = 0,
    this.followersBadge = 0,
    this.visitorsBadge = 0,
    this.balance = 0,
    this.onBack,
    this.onEdit,
    this.onSvip,
    this.onPrestige,
    this.onAgency,
    this.onMedals,
    this.onLevel,
    this.onStore,
    this.onWallet,
    this.onTasks,
    this.onSettings,
  });

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: AnnotatedRegion<SystemUiOverlayStyle>(
        value: SystemUiOverlayStyle.dark.copyWith(
          statusBarColor: Colors.transparent,
          statusBarIconBrightness: Brightness.dark,
          statusBarBrightness: Brightness.light,
        ),
        child: Scaffold(
          backgroundColor: const Color(0xFFF6F7FB),
          body: Container(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [
                  HL.c(0xFFF7EBCB),
                  Color(0xFFFAF6EA),
                  Color(0xFFF6F7FB)
                ],
                stops: [0.0, 0.3, 0.55],
              ),
            ),
            child: SafeArea(
              top: false,
              bottom: false,
              child: SingleChildScrollView(
                // The page background starts at the very top edge.
                // Keep only the bottom inset here; the header handles the
                // device-specific status-bar safe area for its contents.
                padding: const EdgeInsets.only(bottom: 16),
                child: Column(
                  children: [
                    _header(context),
                    const SizedBox(height: 14),
                    _iconsCard(),
                    const SizedBox(height: 14),
                    Container(
                      margin: const EdgeInsets.symmetric(horizontal: 14),
                      decoration: _cardDeco(),
                      clipBehavior: Clip.antiAlias,
                      child: Column(
                        children: [
                          _tile('assets/tgparty/profile/wallet.webp', 'المحفظة',
                              onWallet,
                              trailingCoin: true),
                          const Divider(height: 1, indent: 60, endIndent: 16),
                          _tile('assets/tgparty/profile/tasks.webp', 'المهام',
                              onTasks),
                          const Divider(height: 1, indent: 60, endIndent: 16),
                          _tile('assets/tgparty/profile/settings.webp',
                              'الإعدادات', onSettings),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _header(BuildContext context) {
    final avatar = data.photoUrl ?? '';
    final displayName = data.displayName.trim().isEmpty
        ? 'مستخدم Happy Live'
        : data.displayName;
    return Container(
      margin: EdgeInsets.fromLTRB(
          14, MediaQuery.of(context).padding.top + 12, 14, 0),
      padding: const EdgeInsets.all(16),
      decoration: _cardDeco(),
      child: Column(children: [
        Row(
          children: [
            ClipOval(
              child: SizedBox(
                width: 60,
                height: 60,
                child: avatar.isEmpty
                    ? _avatarFallback()
                    : HappyNetworkImage(
                        avatar,
                        fit: BoxFit.cover,
                        errorBuilder: (_, __, ___) => _avatarFallback(),
                      ),
              ),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    displayName,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: _ink,
                      fontSize: 22,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const SizedBox(height: 4),
                  GestureDetector(
                    onTap: () {
                      Clipboard.setData(ClipboardData(text: data.userId));
                      showCenteredNotification(
                        context,
                        const SnackBar(content: Text('تم النسخ')),
                      );
                    },
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Directionality(
                          textDirection: TextDirection.ltr,
                          child: Text(
                            'ID:${data.userId}',
                            style: const TextStyle(
                              color: _grey,
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        const SizedBox(width: 6),
                        const Icon(Icons.copy_rounded, size: 16, color: _grey),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            IconButton(
              key: const ValueKey('tgparty_edit_profile_button'),
              onPressed: onEdit,
              tooltip: 'تعديل الملف الشخصي',
              icon: Icon(Icons.edit_rounded, color: HL.c(0xFFD9A93C)),
            ),
          ],
        ),
        const SizedBox(height: 20),
        _stats()
      ]),
    );
  }

  Widget _avatarFallback() => Container(
        color: const Color(0xFFE4E4EC),
        child: const Icon(Icons.person, color: Colors.white, size: 30),
      );

  Widget _stats() {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceAround,
      children: [
        _stat('متابعون', followers, badge: followersBadge),
        _stat('إعجاب', likes),
        _stat('زائر', visitors, badge: visitorsBadge),
      ],
    );
  }

  Widget _stat(String label, int value, {int badge = 0}) {
    return Column(
      children: [
        Stack(
          clipBehavior: Clip.none,
          children: [
            Text(
              '$value',
              style: TextStyle(
                color: _ink,
                fontSize: 26,
                fontWeight: FontWeight.w700,
              ),
            ),
            if (badge > 0) Positioned(left: -22, top: -6, child: _badge(badge)),
          ],
        ),
        const SizedBox(height: 4),
        Text(label, style: const TextStyle(color: _grey, fontSize: 13)),
      ],
    );
  }

  Widget _badge(int n) => Container(
        constraints: const BoxConstraints(minWidth: 18, minHeight: 18),
        padding: const EdgeInsets.symmetric(horizontal: 4),
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: _red,
          borderRadius: BorderRadius.circular(10),
        ),
        child: Text(
          '$n',
          style: const TextStyle(
            color: Colors.white,
            fontSize: 11,
            fontWeight: FontWeight.bold,
          ),
        ),
      );

  Widget _banners() {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14),
      child: Row(
        children: [
          Expanded(
            child: _banner(
              'برستيج',
              'assets/profile/prestige.png',
              onPrestige,
              [Color(0xFF5A4630), HL.c(0xFF2A1F14)],
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: _banner(
              'SVIP',
              'assets/profile/svip.png',
              onSvip,
              [Color(0xFF3A4150), HL.c(0xFF14171F)],
            ),
          ),
        ],
      ),
    );
  }

  Widget _banner(
    String text,
    String asset,
    VoidCallback? onTap,
    List<Color> colors,
  ) {
    return GestureDetector(
      onTap: onTap,
      child: AspectRatio(
        aspectRatio: 2.17,
        child: Container(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: HL.c(0xFFD9A93C), width: 2),
            gradient: LinearGradient(colors: colors),
          ),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(16),
            child: Image.asset(
              asset,
              fit: BoxFit.cover,
              width: double.infinity,
              height: double.infinity,
              errorBuilder: (_, __, ___) => Center(
                child: Text(
                  text,
                  style: TextStyle(
                    color: HL.c(0xFFE9C26A),
                    fontSize: 26,
                    fontWeight: FontWeight.w900,
                    fontStyle: FontStyle.italic,
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _iconsCard() {
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 14),
      padding: const EdgeInsets.symmetric(vertical: 14),
      decoration: _cardDeco(),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [
          _gridItem('الوكالة', 'assets/tgparty/profile/agency.webp',
              Icons.shield_rounded, onAgency),
          _gridItem('وسام', 'assets/tgparty/profile/row_medal_84.webp',
              Icons.workspace_premium_rounded, onMedals),
          _gridItem('المستوى', 'assets/tgparty/profile/levels.webp',
              Icons.military_tech_rounded, onLevel),
          _gridItem('المتجر', 'assets/tgparty/profile/store.webp',
              Icons.storefront_rounded, onStore),
        ],
      ),
    );
  }

  Widget _gridItem(
    String label,
    String asset,
    IconData fallback,
    VoidCallback? onTap,
  ) {
    return GestureDetector(
      onTap: onTap,
      behavior: HitTestBehavior.opaque,
      child: Column(
        children: [
          Image.asset(
            asset,
            width: 40,
            height: 40,
            errorBuilder: (_, __, ___) =>
                Icon(fallback, size: 40, color: HL.c(0xFFD9A93C)),
          ),
          const SizedBox(height: 6),
          Text(
            label,
            style: TextStyle(
              color: _ink,
              fontSize: 15,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    );
  }

  Widget _tile(
    String asset,
    String title,
    VoidCallback? onTap, {
    bool trailingCoin = false,
  }) {
    return InkWell(
      onTap: onTap,
      child: SizedBox(
        height: 64,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Row(
            children: [
              Image.asset(asset, width: 34, height: 34),
              const SizedBox(width: 14),
              Text(
                title,
                style: TextStyle(
                  color: _ink,
                  fontSize: 16,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const Spacer(),
              if (trailingCoin) ...[
                Container(
                  width: 16,
                  height: 16,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    gradient: LinearGradient(
                      colors: [HL.c(0xFFF6D27A), HL.c(0xFFD9A93C)],
                    ),
                  ),
                ),
                const SizedBox(width: 6),
                Text(
                  '$balance',
                  style: const TextStyle(
                    color: _grey,
                    fontSize: 16,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(width: 10),
              ],
              const Icon(Icons.chevron_left, color: _grey, size: 26),
            ],
          ),
        ),
      ),
    );
  }

  BoxDecoration _cardDeco() => BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(24),
      );
}

class _ProfileSettingsPage extends StatelessWidget {
  const _ProfileSettingsPage({required this.onLogout});

  final VoidCallback onLogout;

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: const Color(0xFFF6F7FB),
        body: SafeArea(
          child: Column(
            children: [
              SizedBox(
                height: 58,
                child: Row(
                  children: [
                    IconButton(
                      onPressed: () => Navigator.of(context).pop(),
                      icon: const Icon(Icons.arrow_back_ios_new_rounded),
                      color: HL.c(0xFF1E2233),
                      tooltip: 'رجوع',
                    ),
                    Expanded(
                      child: Text(
                        'الإعدادات',
                        textAlign: TextAlign.center,
                        style: TextStyle(
                          color: HL.c(0xFF1E2233),
                          fontSize: 19,
                          fontWeight: FontWeight.w900,
                        ),
                      ),
                    ),
                    const SizedBox(width: 48),
                  ],
                ),
              ),
              const Expanded(child: SizedBox.expand()),
              Padding(
                padding: const EdgeInsets.fromLTRB(18, 12, 18, 18),
                child: SizedBox(
                  width: double.infinity,
                  height: 56,
                  child: ElevatedButton.icon(
                    onPressed: onLogout,
                    icon: const Icon(Icons.logout_rounded, color: Colors.white),
                    label: const Text(
                      'تسجيل الخروج',
                      style: TextStyle(
                        color: Colors.white,
                        fontSize: 16,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFFE53E4D),
                      foregroundColor: Colors.white,
                      elevation: 0,
                      shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(16),
                      ),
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
}
