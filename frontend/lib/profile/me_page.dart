import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:happy_live/widgets/happy_network_image.dart';
import 'package:http/http.dart' as http;

import '../account_switch/switch_accounts_page.dart';
import '../appgo/appgo_settings.dart';
import '../daily_prize/daily_prize_dialog.dart';
import '../gifts/supporters_page.dart';
import '../mall/mall_page.dart';
import '../payment_gateways/charge_agency_page.dart';
import '../ranking/rank_screen.dart';
import '../voice_rooms/moments_page.dart';
import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';
import 'member_card.dart';
import 'profile_assets.dart';

/// صفحة «أنا» بشكل حزمة البروفايل الأصلية: بطاقة رأس داكنة بالصورة
/// والاسم وID والنبذة، عدّادات الزوار والأصدقاء والمتابِعين والمتابَعين،
/// شبكة أيقونات كاملة، وبطاقة إعدادات — بنفس الأيقونات والترتيب.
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

class ProfilePage extends StatelessWidget {
  final ProfileData data;
  final String bio;
  final int followers, following, friends, likes, visitors;
  final int followersBadge, visitorsBadge;
  final int balance;
  final String accessToken;
  final String apiBase;
  final VoidCallback? onBack,
      onMedals,
      onLevel,
      onWallet,
      onSettings,
      onEdit;

  const ProfilePage({
    super.key,
    this.data = const ProfileData(userId: ''),
    this.bio = '',
    this.followers = 0,
    this.following = 0,
    this.friends = 0,
    this.likes = 0,
    this.visitors = 0,
    this.followersBadge = 0,
    this.visitorsBadge = 0,
    this.balance = 0,
    this.accessToken = '',
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
    this.onBack,
    this.onEdit,
    this.onMedals,
    this.onLevel,
    this.onWallet,
    this.onSettings,
  });

  static Color get _pageBg => HL.background;
  static Color get _cardBg => HL.card;
  static Color get _cardBorder => HL.border;

  BoxDecoration _cardDeco() => BoxDecoration(
        color: _cardBg,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: _cardBorder),
      );

  void _openMall(BuildContext context) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => MallPage(accessToken: accessToken),
    ));
  }

  void _openBag(BuildContext context) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => BagPage(accessToken: accessToken),
    ));
  }

  void _openSupport(BuildContext context, String kind) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => AppGoSupportPage(accessToken: accessToken, kind: kind),
    ));
  }

  Future<void> _copyInviteCode(BuildContext context) async {
    await Clipboard.setData(ClipboardData(text: data.userId));
    if (!context.mounted) return;
    showCenteredNotification(context,
        const SnackBar(content: Text('تم نسخ رمز الدعوة (ID حسابك)')));
  }

  void _openSocial(BuildContext context, int tab) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) =>
          ProfileSocialPage(accessToken: accessToken, initialTab: tab),
    ));
  }

  static Future<Map<String, int>>? _statsCache;
  static String _statsToken = '';

  Future<Map<String, int>> _statsFuture() {
    if (accessToken.isEmpty) return Future.value(const {});
    if (_statsCache != null && _statsToken == accessToken) return _statsCache!;
    _statsToken = accessToken;
    _statsCache = () async {
      try {
        final response = await http.get(
          Uri.parse('$apiBase/profile/me/stats'),
          headers: {'Authorization': 'Bearer $accessToken'},
        ).timeout(const Duration(seconds: 15));
        final decoded = jsonDecode(response.body);
        final stats = decoded is Map ? decoded['stats'] : null;
        if (stats is! Map) return const <String, int>{};
        int v(String k) => (stats[k] as num?)?.toInt() ?? 0;
        return {
          'following': v('following'),
          'followers': v('followers'),
          'friends': v('friends'),
          'visitors': v('visitors'),
          'followersBadge': v('followersBadge'),
          'visitorsBadge': v('visitorsBadge'),
          'likes': v('likes'),
        };
      } catch (_) {
        return const <String, int>{};
      }
    }();
    return _statsCache!;
  }

  @override
  Widget build(BuildContext context) {
    // profile.me (themes 1.18.5), labels verbatim from the file:
    // classic كلاسيكي (بطاقة من الأيقونات), grid شبكة اختصارات (عصري),
    // chips شرائح وأيقونات سريعة (زجاجي), header_art غلاف فني مع
    // شبكات أيقونات (نقي), mico رأس متدرّج مع زرّين للرصيد وبانر VIP
    // وبلاطات (ميكو), nuo Naddy Star, snapy V-One. Same sections and
    // buttons; the look picks their order and the header's dress.
    final look = HL.look('profile.me');
    final sections = <Widget>[];
    void add(Widget w) {
      if (sections.isNotEmpty) sections.add(const SizedBox(height: 14));
      sections.add(w);
    }

    switch (look) {
      case 'grid':
        add(_header(context));
        add(_gridCard(context));
        add(_walletBanner(context));
        add(_vipWealthCards(context));
        add(_rowsCard(context));
        add(_settingsCard(context));
      case 'chips':
        add(_header(context));
        add(_quickChips(context));
        add(_walletBanner(context));
        add(_gridCard(context));
        add(_rowsCard(context));
        add(_settingsCard(context));
      case 'header_art':
        add(ThemeHeader(child: _header(context)));
        add(_gridCard(context));
        add(_walletBanner(context));
        add(_vipWealthCards(context));
        add(_rowsCard(context));
        add(_settingsCard(context));
      case 'mico':
        add(ThemeHeader(child: _header(context)));
        add(_balanceButtons(context));
        add(_vipWealthCards(context));
        add(_gridCard(context));
        add(_rowsCard(context));
        add(_settingsCard(context));
      case 'nuo':
      case 'snapy':
        // Naddy Star / V-One as the file's own pictures draw the page
        // (shots/nuo/profile_me-light.webp): the ornate header, the
        // gold wallet banner, the wealth/VIP cards, then the rows.
        add(ThemeHeader(child: _header(context)));
        add(_walletBanner(context));
        add(_vipWealthCards(context));
        add(_rowsCard(context));
        add(_settingsCard(context));
      default: // classic: the page's own look
        add(_header(context));
        add(_walletBanner(context));
        add(_vipWealthCards(context));
        add(_gridCard(context));
        add(_rowsCard(context));
        add(_settingsCard(context));
    }
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: _pageBg,
        body: SafeArea(
          bottom: false,
          child: SingleChildScrollView(
            padding: const EdgeInsets.only(bottom: 24),
            child: Column(children: sections),
          ),
        ),
      ),
    );
  }

  /// chips look: quick-action chips above the sections.
  Widget _quickChips(BuildContext context) {
    final chips = <(String, VoidCallback?)>[
      ('محفظتي', onWallet),
      ('المتجر', () => _openMall(context)),
      ('حقيبتي', () => _openBag(context)),
      ('المستوى', onLevel),
      ('الأوسمة', onMedals),
    ];
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14),
      child: Wrap(
        spacing: 8,
        runSpacing: 8,
        children: [
          for (final (label, onTap) in chips)
            ActionChip(
              label: Text(label),
              onPressed: onTap,
              backgroundColor: _cardBg,
              side: BorderSide(color: _cardBorder),
              labelStyle: TextStyle(
                  color: HL.text, fontSize: 13, fontWeight: FontWeight.w700),
            ),
        ],
      ),
    );
  }

  /// mico look: two balance buttons under the gradient header.
  Widget _balanceButtons(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14),
      child: Row(
        children: [
          Expanded(
            child: FilledButton.icon(
              onPressed: onWallet,
              icon: const Icon(Icons.account_balance_wallet_rounded),
              label: Text('الكوينز $balance'),
              style: FilledButton.styleFrom(
                  backgroundColor: HL.primary, foregroundColor: HL.onPrimary),
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: OutlinedButton.icon(
              onPressed: onLevel,
              icon: const Icon(Icons.military_tech_rounded),
              label: const Text('المستوى'),
              style: OutlinedButton.styleFrom(
                  foregroundColor: HL.primary,
                  side: BorderSide(color: HL.primary)),
            ),
          ),
        ],
      ),
    );
  }

  Widget _header(BuildContext context) {
    final avatar = data.photoUrl ?? '';
    final displayName =
        data.displayName.trim().isEmpty ? 'مستخدم Happy Live' : data.displayName;
    return Container(
      margin: const EdgeInsets.fromLTRB(14, 12, 14, 0),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: _cardBorder),
        gradient: LinearGradient(
          begin: Alignment.topRight,
          end: Alignment.bottomLeft,
          colors: [HL.surfaceAlt, HL.card, HL.backgroundAlt],
        ),
      ),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              children: [
                GestureDetector(
                  onTap: onEdit,
                  child: Stack(
                    children: [
                      HappyNetworkAvatar(
                        url: avatar,
                        size: 72,
                        backgroundColor: HL.secondary,
                        fallback: Text(
                          displayName.characters.first.toUpperCase(),
                          style: const TextStyle(
                              color: Colors.white,
                              fontSize: 30,
                              fontWeight: FontWeight.w900),
                        ),
                      ),
                      PositionedDirectional(
                        end: 0,
                        bottom: 0,
                        child: Image.asset(ProfileAssets.plus,
                            width: 20, height: 20),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Flexible(
                            child: Text(displayName,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                    color: HL.text,
                                    fontSize: 19,
                                    fontWeight: FontWeight.w800)),
                          ),
                          // Account Switch 1.1.20: the arrow beside the
                          // name in the profile header (44x44 target).
                          SizedBox(
                            width: 44,
                            height: 44,
                            child: IconButton(
                              tooltip: 'تبديل الحساب',
                              padding: EdgeInsets.zero,
                              onPressed: accessToken.isEmpty
                                  ? null
                                  : () => Navigator.of(context).push(
                                        MaterialPageRoute<void>(
                                          builder: (_) => SwitchAccountsPage(
                                            apiBase: apiBase,
                                            accessToken: accessToken,
                                          ),
                                        ),
                                      ),
                              icon: Icon(Icons.keyboard_arrow_down_rounded,
                                  color: HL.textSecondary),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 5),
                      GestureDetector(
                        onTap: () {
                          Clipboard.setData(ClipboardData(text: data.userId));
                          showCenteredNotification(context,
                              const SnackBar(content: Text('تم النسخ')));
                        },
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 9, vertical: 3),
                          decoration: BoxDecoration(
                            color: HL.surfaceAlt,
                            borderRadius: BorderRadius.circular(11),
                            border:
                                Border.all(color: HL.border),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Directionality(
                                textDirection: TextDirection.ltr,
                                child: Text('ID: ${data.userId}',
                                    style: TextStyle(
                                        color: HL.textSecondary,
                                        fontSize: 12,
                                        fontWeight: FontWeight.w700)),
                              ),
                              const SizedBox(width: 5),
                              Icon(Icons.copy_rounded,
                                  size: 13, color: HL.faint),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 6),
                      GestureDetector(
                        onTap: onEdit,
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(Icons.edit_rounded,
                                size: 13, color: HL.faint),
                            const SizedBox(width: 4),
                            Flexible(
                              child: Text(
                                bio.trim().isEmpty
                                    ? 'هذا الشخص كسول جدًا، لم يكتب شيئًا بعد…'
                                    : bio,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                    color: HL.textSecondary, fontSize: 12),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  key: const ValueKey('profile_edit_button'),
                  onPressed: onEdit,
                  tooltip: 'تعديل الملف الشخصي',
                  icon: Icon(Icons.edit_rounded, color: HL.textSecondary),
                ),
              ],
            ),
          ),
          Divider(height: 1, color: _cardBorder),
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 14),
            child: FutureBuilder<Map<String, int>>(
              future: _statsFuture(),
              builder: (context, snap) {
                final s = snap.data ?? const <String, int>{};
                return Row(
                  children: [
                    _stat(context, 'أتابعهم', s['following'] ?? following, 2),
                    _stat(context, 'يتابعوني', s['followers'] ?? followers, 1,
                        badge: s['followersBadge'] ?? followersBadge),
                    _stat(context, 'الأصدقاء', s['friends'] ?? friends, 0),
                    _stat(context, 'الزوار', s['visitors'] ?? visitors, 3,
                        badge: s['visitorsBadge'] ?? visitorsBadge),
                  ],
                );
              },
            ),
          ),
        ],
      ),
    );
  }

  Widget _stat(BuildContext context, String label, int value, int tab,
      {int badge = 0}) {
    return Expanded(
      child: GestureDetector(
        onTap: () => _openSocial(context, tab),
        behavior: HitTestBehavior.opaque,
        child: Column(
          children: [
            Stack(
              clipBehavior: Clip.none,
              children: [
                Text('$value',
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 17,
                        fontWeight: FontWeight.w800)),
                if (badge > 0)
                  PositionedDirectional(
                    start: -20,
                    top: -6,
                    child: Container(
                      constraints:
                          const BoxConstraints(minWidth: 18, minHeight: 18),
                      padding: const EdgeInsets.symmetric(horizontal: 4),
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: const Color(0xFFE53E4D),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Text('$badge',
                          style: const TextStyle(
                              color: Colors.white,
                              fontSize: 11,
                              fontWeight: FontWeight.bold)),
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 3),
            Text(label,
                style: TextStyle(color: HL.textSecondary, fontSize: 12)),
          ],
        ),
      ),
    );
  }

  Widget _walletBanner(BuildContext context) {
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 14),
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(20),
        gradient: LinearGradient(colors: [HL.primary, HL.secondary]),
      ),
      child: Row(
        children: [
          Image.asset(ProfileAssets.coinBg, width: 44, height: 44),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('الكوينز',
                    style: TextStyle(
                        color: HL.onPrimary,
                        fontSize: 13,
                        fontWeight: FontWeight.w700)),
                Text('$balance',
                    style: TextStyle(
                        color: HL.onPrimary,
                        fontSize: 22,
                        fontWeight: FontWeight.w900)),
              ],
            ),
          ),
          ElevatedButton(
            onPressed: onWallet,
            style: ElevatedButton.styleFrom(
              backgroundColor: HL.onPrimary,
              foregroundColor: HL.primary,
              elevation: 0,
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(18)),
            ),
            child: const Text('شحن الكوينز'),
          ),
        ],
      ),
    );
  }

  Widget _vipWealthCards(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 14),
      child: Row(
        children: [
          Expanded(
            child: GestureDetector(
              onTap: onLevel,
              child: ClipRRect(
                borderRadius: BorderRadius.circular(18),
                child: Stack(
                  children: [
                    Image.asset(ProfileAssets.wealthCard,
                        height: 92, width: double.infinity, fit: BoxFit.cover),
                    PositionedDirectional(
                      start: 12,
                      top: 12,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: const [
                          Text('الثراء',
                              style: TextStyle(
                                  color: Colors.white,
                                  fontSize: 16,
                                  fontWeight: FontWeight.w900)),
                          Text('مستوى الثراء',
                              style: TextStyle(
                                  color: Colors.white70, fontSize: 11)),
                        ],
                      ),
                    ),
                    PositionedDirectional(
                      end: 6,
                      bottom: 0,
                      child:
                          Image.asset(ProfileAssets.wealthShield, height: 72),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _gridCard(BuildContext context) {
    final items = <(String, String, VoidCallback?)>[
      ('محفظتي', ProfileAssets.micoBag, onWallet),
      ('المستوى', ProfileAssets.levels, onLevel),
      ('رمز الدعوة', ProfileAssets.invitation,
          () => _copyInviteCode(context)),
      ('خدمة العملاء', ProfileAssets.support,
          () => _openSupport(context, 'support')),
      ('المتجر', ProfileAssets.shop, () => _openMall(context)),
      ('حقيبتي', ProfileAssets.decoration, () => _openBag(context)),
      ('المحظورون', ProfileAssets.black, () => _openSocial(context, 4)),
      // ranking 1.8.0 زر الكأس + daily_prize 1.4.9 مدخل القائمة.
      ('تصنيف', '../mobile/lib/src/features/profile/assets/me_looks/snapy/svc_rank.png',
          () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => RankScreen(accessToken: accessToken, apiBase: apiBase)))),
      ('تسجيل الدخول اليومي', DailyPrize.menuIcon,
          () => DailyPrize.show(context, apiBase: apiBase, accessToken: accessToken)),
      // gifts 1.3.11: الداعمون + الهدايا المرسلة بأيقونة الحزمة.
      ('الداعمون', 'assets/gifts/gifts_192.webp',
          () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => SupportersPage(accessToken: accessToken, apiBase: apiBase)))),
      // moments 1.4.25 + payment-gateways 1.10.186 بأيقونات الحزم.
      ('لحظات', 'assets/moments/moment.webp',
          () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => MomentsPage(accessToken: accessToken)))),
      ('وكالة الشحن', 'assets/payment_gateways/charge_agency.webp',
          () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => ChargeAgencyPage(apiBase: apiBase, accessToken: accessToken)))),
      ('الهدايا المرسلة', 'assets/gifts/briefcase.png',
          () => Navigator.of(context).push(MaterialPageRoute<void>(
              builder: (_) => SupportersPage(accessToken: accessToken, apiBase: apiBase, sentOnly: true)))),
    ];
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 14),
      padding: const EdgeInsets.symmetric(vertical: 18, horizontal: 8),
      decoration: _cardDeco(),
      child: GridView.builder(
        shrinkWrap: true,
        physics: const NeverScrollableScrollPhysics(),
        itemCount: items.length,
        gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
          crossAxisCount: 4,
          mainAxisSpacing: 22,
          crossAxisSpacing: 6,
          childAspectRatio: .82,
        ),
        itemBuilder: (context, index) {
          final (label, asset, onTap) = items[index];
          return GestureDetector(
            onTap: onTap,
            behavior: HitTestBehavior.opaque,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Image.asset(asset, width: 52, height: 52, fit: BoxFit.contain),
                const SizedBox(height: 7),
                Text(label,
                    maxLines: 2,
                    textAlign: TextAlign.center,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 13,
                        fontWeight: FontWeight.w700)),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _rowsCard(BuildContext context) {
    Widget tile(String asset, String title, VoidCallback? onTap) {
      return InkWell(
        onTap: onTap,
        child: SizedBox(
          height: 64,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Row(
              children: [
                Image.asset(asset, width: 36, height: 36, fit: BoxFit.contain),
                const SizedBox(width: 14),
                Text(title,
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 16,
                        fontWeight: FontWeight.w700)),
                const Spacer(),
                Icon(Icons.chevron_left, color: HL.faint, size: 26),
              ],
            ),
          ),
        ),
      );
    }

    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 14),
      decoration: _cardDeco(),
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          tile(ProfileAssets.medal, 'الأوسمة', onMedals),
          Divider(height: 1, indent: 66, endIndent: 16, color: _cardBorder),
          tile(ProfileAssets.feedback, 'الملاحظات',
              () => _openSupport(context, 'feedback')),
        ],
      ),
    );
  }

  Widget _settingsCard(BuildContext context) {
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 14),
      decoration: _cardDeco(),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onSettings,
        child: SizedBox(
          height: 72,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Row(
              children: [
                Image.asset(ProfileAssets.settings, width: 36, height: 36),
                const SizedBox(width: 14),
                Text('الإعدادات',
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 16,
                        fontWeight: FontWeight.w700)),
                const Spacer(),
                Icon(Icons.chevron_left, color: HL.faint, size: 26),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// قوائم الأصدقاء/المتابِعين/المتابَعين/الزوار/المحظورين بشكل الحزمة.
class ProfileSocialPage extends StatefulWidget {
  const ProfileSocialPage({
    super.key,
    required this.accessToken,
    this.initialTab = 0,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
  });

  final String accessToken;
  final int initialTab;
  final String apiBase;

  @override
  State<ProfileSocialPage> createState() => _ProfileSocialPageState();
}

class _ProfileSocialPageState extends State<ProfileSocialPage>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs =
      TabController(length: 6, vsync: this, initialIndex: widget.initialTab.clamp(0, 5));
  static const _paths = ['friends', 'followers', 'following', 'visitors', 'blocked', 'friend-requests'];
  static const _empty = [
    'يبدو أنه لا يوجد أصدقاء هنا! 😔',
    'يبدو أنه لا يوجد متابعون هنا 😔',
    'يبدو أنه لا يوجد متابَعون هنا 😔',
    'يبدو أنه لا يوجد زوار هنا 😔',
    'لا أحد محظور',
    'لا توجد طلبات صداقة',
  ];
  final Map<int, List<Map<String, dynamic>>> _rows = {};
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _tabs.addListener(() {
      if (!_tabs.indexIsChanging) _load(_tabs.index);
    });
    _load(widget.initialTab);
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  Future<void> _load(int tab) async {
    if (_rows.containsKey(tab)) return;
    setState(() => _loading = true);
    try {
      final response = await http.get(
        Uri.parse('${widget.apiBase}/users/me/${_paths[tab]}'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      final list = decoded is Map
          ? (decoded['users'] ?? decoded[_paths[tab]] ?? decoded['rows'])
          : null;
      _rows[tab] = (list as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList(growable: false);
    } catch (_) {
      _rows[tab] = const [];
    }
    if (mounted) setState(() => _loading = false);
  }


  Future<void> _act(String path, String method, int tab, Map<String, dynamic> user) async {
    try {
      final uri = Uri.parse('${widget.apiBase}$path');
      final headers = {'Authorization': 'Bearer ${widget.accessToken}', 'Content-Type': 'application/json'};
      final response = method == 'DELETE'
          ? await http.delete(uri, headers: headers)
          : await http.post(uri, headers: headers, body: '{}');
      if (response.statusCode >= 400) throw Exception('failed');
      if (!mounted) return;
      setState(() {
        if (tab == 4 || tab == 5) {
          _rows[tab]?.remove(user);
        } else {
          user['following'] = user['following'] != true;
        }
      });
      ProfilePage._statsCache = null;
    } catch (_) {
      if (mounted) {
        showCenteredNotification(context,
            const SnackBar(content: Text('تعذر تنفيذ الطلب. حاول مرة أخرى')));
      }
    }
  }

  Widget? _rowAction(int tab, Map<String, dynamic> user) {
    final id = (user['userId'] ?? user['id'] ?? '').toString();
    if (id.isEmpty) return null;
    if (tab == 5) {
      return Row(mainAxisSize: MainAxisSize.min, children: [
        IconButton(
          tooltip: 'قبول',
          icon: Icon(Icons.check_circle_rounded, color: HL.primary),
          onPressed: () => _act('/profile/friend-requests/$id/accept', 'POST', tab, user),
        ),
        IconButton(
          tooltip: 'رفض',
          icon: Icon(Icons.cancel_rounded, color: HL.faint),
          onPressed: () => _act('/profile/friend-requests/$id/decline', 'POST', tab, user),
        ),
      ]);
    }
    if (tab == 4) {
      return TextButton(
        onPressed: () => _act('/profile/blocks/$id', 'DELETE', tab, user),
        child: const Text('إلغاء الحظر'),
      );
    }
    final following = user['following'] == true;
    return TextButton(
      onPressed: () => _act('/users/$id/follow', 'POST', tab, user),
      child: Text(following ? 'إلغاء المتابعة' : 'متابعة'),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: ProfilePage._pageBg,
        appBar: AppBar(
          backgroundColor: HL.header,
          foregroundColor: HL.text,
          elevation: 0,
          title: const Text('الأصدقاء', style: TextStyle(fontWeight: FontWeight.w900)),
          bottom: TabBar(
            controller: _tabs,
            isScrollable: true,
            labelColor: HL.primary,
            unselectedLabelColor: HL.textSecondary,
            indicatorColor: HL.primary,
            tabs: const [
              Tab(text: 'الأصدقاء'),
              Tab(text: 'يتابعوني'),
              Tab(text: 'أتابعهم'),
              Tab(text: 'الزوار'),
              Tab(text: 'المحظورون'),
              Tab(text: 'طلبات الصداقة'),
            ],
          ),
        ),
        body: TabBarView(
          controller: _tabs,
          children: [
            for (var tab = 0; tab < 6; tab++)
              _loading && !_rows.containsKey(tab)
                  ? const Center(child: CircularProgressIndicator())
                  : (_rows[tab] ?? const []).isEmpty
                      ? Center(
                          child: Text(_empty[tab],
                              style: TextStyle(color: HL.textSecondary)))
                      : ListView.builder(
                          itemCount: _rows[tab]!.length,
                          itemBuilder: (context, index) {
                            final user = _rows[tab]![index];
                            final name =
                                (user['name'] ?? user['displayName'] ?? 'مستخدم')
                                    .toString();
                            return MemberCard(
                              name: name,
                              avatarUrl: (user['avatarUrl'] ?? user['avatar'] ?? '').toString(),
                              userCode: '${user['userCode'] ?? user['happy_id'] ?? user['id'] ?? ''}',
                              country: '${user['country'] ?? ''}',
                              trailing: _rowAction(tab, user),
                            );
                          },
                        ),
          ],
        ),
      ),
    );
  }
}

class ProfileSettingsPage extends StatelessWidget {
  const ProfileSettingsPage({
    super.key,
    required this.onLogout,
    this.onEdit,
    this.accessToken = '',
  });

  final VoidCallback onLogout;
  final VoidCallback? onEdit;
  final String accessToken;

  @override
  Widget build(BuildContext context) {
    // App Go 1.1.8 settings screen (account settings, appearance, language,
    // notifications, support, clear cache, about, privacy, delete, logout),
    // keeping the existing blocked-users and decoration (mall) entries.
    return AppGoSettingsPage(
      accessToken: accessToken,
      onLogout: onLogout,
      onEdit: onEdit,
      onBlocked: () {
        Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) =>
              ProfileSocialPage(accessToken: accessToken, initialTab: 4),
        ));
      },
      onDecoration: () {
        Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) => MallPage(accessToken: accessToken),
        ));
      },
    );
  }
}
