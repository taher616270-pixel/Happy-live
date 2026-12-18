import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:happy_live/widgets/happy_network_image.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';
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
  final ValueChanged<String>? onSoon;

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
    this.onSoon,
  });

  static const Color _pageBg = Color(0xFF070B16);
  static const Color _cardBg = Color(0xFF0D1526);
  static const Color _cardBorder = Color(0xFF1B2A47);

  BoxDecoration _cardDeco() => BoxDecoration(
        color: _cardBg,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: _cardBorder),
      );

  void _soon(BuildContext context, String label) {
    if (onSoon != null) {
      onSoon!(label);
    } else {
      showCenteredNotification(
          context, SnackBar(content: Text('جاري تفعيل الميزة: $label')));
    }
  }

  void _openSocial(BuildContext context, int tab) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) =>
          ProfileSocialPage(accessToken: accessToken, initialTab: tab),
    ));
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: _pageBg,
        body: SafeArea(
          bottom: false,
          child: SingleChildScrollView(
            padding: const EdgeInsets.only(bottom: 24),
            child: Column(
              children: [
                _header(context),
                const SizedBox(height: 14),
                _walletBanner(context),
                const SizedBox(height: 14),
                _vipWealthCards(context),
                const SizedBox(height: 14),
                _gridCard(context),
                const SizedBox(height: 14),
                _rowsCard(context),
                const SizedBox(height: 14),
                _settingsCard(context),
              ],
            ),
          ),
        ),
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
        gradient: const LinearGradient(
          begin: Alignment.topRight,
          end: Alignment.bottomLeft,
          colors: [Color(0xFF0B2E35), Color(0xFF0D1526), Color(0xFF0A1020)],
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
                        backgroundColor: const Color(0xFF2A1B8F),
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
                      Text(displayName,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                              color: Colors.white,
                              fontSize: 19,
                              fontWeight: FontWeight.w800)),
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
                            color: Colors.white.withOpacity(.08),
                            borderRadius: BorderRadius.circular(11),
                            border:
                                Border.all(color: Colors.white.withOpacity(.14)),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Directionality(
                                textDirection: TextDirection.ltr,
                                child: Text('ID: ${data.userId}',
                                    style: const TextStyle(
                                        color: Colors.white70,
                                        fontSize: 12,
                                        fontWeight: FontWeight.w700)),
                              ),
                              const SizedBox(width: 5),
                              const Icon(Icons.copy_rounded,
                                  size: 13, color: Colors.white54),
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
                            const Icon(Icons.edit_rounded,
                                size: 13, color: Colors.white54),
                            const SizedBox(width: 4),
                            Flexible(
                              child: Text(
                                bio.trim().isEmpty
                                    ? 'هذا الشخص كسول جدًا، لم يكتب شيئًا بعد…'
                                    : bio,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                    color: Colors.white60, fontSize: 12),
                              ),
                            ),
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
                  icon: const Icon(Icons.edit_rounded, color: Colors.white70),
                ),
              ],
            ),
          ),
          const Divider(height: 1, color: _cardBorder),
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 14),
            child: Row(
              children: [
                _stat(context, 'أتابعهم', following, 2),
                _stat(context, 'يتابعوني', followers, 1, badge: followersBadge),
                _stat(context, 'الأصدقاء', friends, 0),
                _stat(context, 'الزوار', visitors, 3, badge: visitorsBadge),
              ],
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
                    style: const TextStyle(
                        color: Colors.white,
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
                style: const TextStyle(color: Colors.white60, fontSize: 12)),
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
        gradient: LinearGradient(colors: [HL.c(0xFFF6D27A), HL.c(0xFFD9A93C)]),
      ),
      child: Row(
        children: [
          Image.asset(ProfileAssets.coinBg, width: 44, height: 44),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('الكوينز',
                    style: TextStyle(
                        color: Color(0xFF4A3200),
                        fontSize: 13,
                        fontWeight: FontWeight.w700)),
                Text('$balance',
                    style: const TextStyle(
                        color: Color(0xFF2A1D00),
                        fontSize: 22,
                        fontWeight: FontWeight.w900)),
              ],
            ),
          ),
          ElevatedButton(
            onPressed: onWallet,
            style: ElevatedButton.styleFrom(
              backgroundColor: const Color(0xFF2A1D00),
              foregroundColor: Colors.white,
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
              onTap: onSvip ?? () => _soon(context, 'VIP'),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(18),
                child: Stack(
                  children: [
                    Image.asset(ProfileAssets.vipCard,
                        height: 92, width: double.infinity, fit: BoxFit.cover),
                    PositionedDirectional(
                      start: 12,
                      top: 12,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('كن VIP',
                              style: TextStyle(
                                  color: Colors.white,
                                  fontSize: 16,
                                  fontWeight: FontWeight.w900)),
                          Text(data.vipText,
                              style: const TextStyle(
                                  color: Colors.white70, fontSize: 11)),
                        ],
                      ),
                    ),
                    PositionedDirectional(
                      end: 6,
                      bottom: 0,
                      child: Image.asset(ProfileAssets.vipLion, height: 72),
                    ),
                  ],
                ),
              ),
            ),
          ),
          const SizedBox(width: 10),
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
      ('الوكالة', ProfileAssets.agency, onAgency),
      ('وكالة الشحن', ProfileAssets.micoAgency, () => _soon(context, 'وكالة الشحن')),
      ('CP', ProfileAssets.family, () => _soon(context, 'CP')),
      ('العائلة', ProfileAssets.micoFamily, () => _soon(context, 'العائلة')),
      ('الحقيبة', ProfileAssets.decoration, () => _soon(context, 'الحقيبة')),
      ('رمز الدعوة', ProfileAssets.invitation, () => _soon(context, 'رمز الدعوة')),
      ('خدمة العملاء', ProfileAssets.support, () => _soon(context, 'خدمة العملاء')),
      ('المتجر', ProfileAssets.shop, onStore),
      ('VIP', ProfileAssets.vip, onSvip ?? () => _soon(context, 'VIP')),
      ('المحظورون', ProfileAssets.black, () => _openSocial(context, 4)),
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
                    style: const TextStyle(
                        color: Colors.white,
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
                    style: const TextStyle(
                        color: Colors.white,
                        fontSize: 16,
                        fontWeight: FontWeight.w700)),
                const Spacer(),
                const Icon(Icons.chevron_left, color: Colors.white38, size: 26),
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
          tile(ProfileAssets.rowTask, 'المهام', onTasks),
          const Divider(height: 1, indent: 66, endIndent: 16, color: _cardBorder),
          tile(ProfileAssets.medal, 'الأوسمة', onMedals),
          const Divider(height: 1, indent: 66, endIndent: 16, color: _cardBorder),
          tile(ProfileAssets.decoration, 'الزخرفة', () => _soon(context, 'الزخرفة')),
          const Divider(height: 1, indent: 66, endIndent: 16, color: _cardBorder),
          tile(ProfileAssets.micoBroadcaster, 'مركز المذيع', () => _soon(context, 'مركز المذيع')),
          const Divider(height: 1, indent: 66, endIndent: 16, color: _cardBorder),
          tile(ProfileAssets.feedback, 'الملاحظات', () => _soon(context, 'الملاحظات')),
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
                const Text('الإعدادات',
                    style: TextStyle(
                        color: Colors.white,
                        fontSize: 16,
                        fontWeight: FontWeight.w700)),
                const Spacer(),
                const Icon(Icons.chevron_left, color: Colors.white38, size: 26),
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
      TabController(length: 5, vsync: this, initialIndex: widget.initialTab);
  static const _paths = ['friends', 'followers', 'following', 'visitors', 'blocked'];
  static const _empty = [
    'يبدو أنه لا يوجد أصدقاء هنا! 😔',
    'يبدو أنه لا يوجد متابعون هنا 😔',
    'يبدو أنه لا يوجد متابَعون هنا 😔',
    'يبدو أنه لا يوجد زوار هنا 😔',
    'لا أحد محظور',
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

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: ProfilePage._pageBg,
        appBar: AppBar(
          backgroundColor: ProfilePage._pageBg,
          foregroundColor: Colors.white,
          elevation: 0,
          title: const Text('الأصدقاء', style: TextStyle(fontWeight: FontWeight.w900)),
          bottom: TabBar(
            controller: _tabs,
            isScrollable: true,
            labelColor: HL.primary,
            unselectedLabelColor: Colors.white60,
            indicatorColor: HL.primary,
            tabs: const [
              Tab(text: 'الأصدقاء'),
              Tab(text: 'يتابعوني'),
              Tab(text: 'أتابعهم'),
              Tab(text: 'الزوار'),
              Tab(text: 'المحظورون'),
            ],
          ),
        ),
        body: TabBarView(
          controller: _tabs,
          children: [
            for (var tab = 0; tab < 5; tab++)
              _loading && !_rows.containsKey(tab)
                  ? const Center(child: CircularProgressIndicator())
                  : (_rows[tab] ?? const []).isEmpty
                      ? Center(
                          child: Text(_empty[tab],
                              style: const TextStyle(color: Colors.white60)))
                      : ListView.builder(
                          itemCount: _rows[tab]!.length,
                          itemBuilder: (context, index) {
                            final user = _rows[tab]![index];
                            final name =
                                (user['name'] ?? user['displayName'] ?? 'مستخدم')
                                    .toString();
                            return ListTile(
                              leading: HappyNetworkAvatar(
                                url: (user['avatarUrl'] ?? user['avatar'] ?? '')
                                    .toString(),
                                size: 48,
                                fallback: Text(name.characters.first,
                                    style: const TextStyle(color: Colors.white)),
                              ),
                              title: Text(name,
                                  style: const TextStyle(color: Colors.white)),
                              subtitle: Text(
                                  'ID: ${user['userCode'] ?? user['happy_id'] ?? user['id'] ?? ''}',
                                  style:
                                      const TextStyle(color: Colors.white54)),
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
    this.onSoon,
    this.accessToken = '',
  });

  final VoidCallback onLogout;
  final VoidCallback? onEdit;
  final ValueChanged<String>? onSoon;
  final String accessToken;

  @override
  Widget build(BuildContext context) {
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
                    style: const TextStyle(
                        color: Colors.white,
                        fontSize: 16,
                        fontWeight: FontWeight.w700)),
                const Spacer(),
                const Icon(Icons.chevron_left, color: Colors.white38, size: 26),
              ],
            ),
          ),
        ),
      );
    }

    void soon(String label) {
      if (onSoon != null) {
        onSoon!(label);
      } else {
        showCenteredNotification(
            context, SnackBar(content: Text('جاري تفعيل الميزة: $label')));
      }
    }

    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: ProfilePage._pageBg,
        appBar: AppBar(
          backgroundColor: ProfilePage._pageBg,
          foregroundColor: Colors.white,
          elevation: 0,
          title: const Text('الإعدادات',
              style: TextStyle(fontWeight: FontWeight.w900)),
        ),
        body: SafeArea(
          child: Column(
            children: [
              Container(
                margin: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: ProfilePage._cardBg,
                  borderRadius: BorderRadius.circular(20),
                  border: Border.all(color: ProfilePage._cardBorder),
                ),
                clipBehavior: Clip.antiAlias,
                child: Column(
                  children: [
                    tile(ProfileAssets.settings, 'تعديل الملف الشخصي', onEdit),
                    const Divider(height: 1, indent: 66, endIndent: 16, color: ProfilePage._cardBorder),
                    tile(ProfileAssets.black, 'المحظورون', () {
                      Navigator.of(context).push(MaterialPageRoute<void>(
                        builder: (_) => ProfileSocialPage(
                            accessToken: accessToken, initialTab: 4),
                      ));
                    }),
                    const Divider(height: 1, indent: 66, endIndent: 16, color: ProfilePage._cardBorder),
                    tile(ProfileAssets.decoration, 'الزخرفة', () => soon('الزخرفة')),
                    const Divider(height: 1, indent: 66, endIndent: 16, color: ProfilePage._cardBorder),
                    tile(ProfileAssets.support, 'خدمة العملاء', () => soon('خدمة العملاء')),
                    const Divider(height: 1, indent: 66, endIndent: 16, color: ProfilePage._cardBorder),
                    tile(ProfileAssets.feedback, 'الملاحظات', () => soon('الملاحظات')),
                  ],
                ),
              ),
              const Spacer(),
              Padding(
                padding: const EdgeInsets.fromLTRB(18, 12, 18, 18),
                child: SizedBox(
                  width: double.infinity,
                  height: 56,
                  child: ElevatedButton.icon(
                    onPressed: onLogout,
                    icon: const Icon(Icons.logout_rounded, color: Colors.white),
                    label: const Text('تسجيل الخروج',
                        style: TextStyle(
                            color: Colors.white,
                            fontSize: 16,
                            fontWeight: FontWeight.w900)),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: const Color(0xFFE53E4D),
                      foregroundColor: Colors.white,
                      elevation: 0,
                      shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(16)),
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
