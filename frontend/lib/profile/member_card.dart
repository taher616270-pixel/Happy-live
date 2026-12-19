import 'package:flutter/material.dart';

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';

/// بطاقة بروفايل العضو (person_look في حزمة البروفايل 2.11.47):
/// صورة بإطارها، الاسم، العلم والدولة، وID — نفس صف المستخدم في
/// قوائم الحزمة (أتابعهم/يتابعوني/الأصدقاء/الزوار)، وزرّها بحسب
/// القائمة يمرّره المستدعي كما في الحزمة.
class MemberCard extends StatelessWidget {
  const MemberCard({
    super.key,
    required this.name,
    this.avatarUrl = '',
    this.userCode = '',
    this.country = '',
    this.trailing,
    this.onTap,
  });
  final String name, avatarUrl, userCode, country;
  final Widget? trailing;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      onTap: onTap,
      leading: HappyNetworkAvatar(
        url: avatarUrl,
        size: 48,
        backgroundColor: HL.secondary,
        fallback: Text(name.trim().isEmpty ? 'م' : name.characters.first,
            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900)),
      ),
      title: Text(name.trim().isEmpty ? 'مستخدم' : name,
          maxLines: 1, overflow: TextOverflow.ellipsis,
          style: TextStyle(color: HL.text, fontWeight: FontWeight.w800)),
      subtitle: Text(
        [if (country.isNotEmpty) country, if (userCode.isNotEmpty) 'ID: $userCode'].join(' · '),
        style: TextStyle(color: HL.textSecondary, fontSize: 12),
      ),
      trailing: trailing,
    );
  }
}
