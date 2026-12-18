import 'package:flutter/material.dart';

import '../levels/levels_page.dart';
import '../mall/mall_page.dart';
import '../profile/me_page.dart';

export '../profile/me_page.dart';

/// واجهة توافق مع main: تعرض صفحة «أنا» بشكل حزمة البروفايل الأصلية.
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
    this.accessToken = '',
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
  final String accessToken;

  @override
  Widget build(BuildContext context) {
    return ProfilePage(
      data: ProfileData(displayName: name, userId: userId, photoUrl: photoUrl),
      bio: bio,
      balance: balance,
      accessToken: accessToken,
      onEdit: onEdit,
      onPrestige: () => onSoon('برستيج'),
      onSvip: () => onSoon('SVIP'),
      onAgency: () => onSoon('الوكالة'),
      onMedals: () {
        Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) => LevelsPage(
            accessToken: accessToken,
            name: name,
            avatarUrl: photoUrl ?? '',
          ),
        ));
      },
      onLevel: () {
        Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) => LevelsPage(
            accessToken: accessToken,
            name: name,
            avatarUrl: photoUrl ?? '',
          ),
        ));
      },
      onStore: () {
        Navigator.of(context).push(MaterialPageRoute<void>(
          builder: (_) => MallPage(accessToken: accessToken),
        ));
      },
      onWallet: onWallet ?? () => onSoon('المحفظة'),
      onTasks: () => onSoon('مركز المهام'),
      onSoon: onSoon,
      onSettings: () {
        Navigator.of(context).push(
          PageRouteBuilder<void>(
            opaque: true,
            pageBuilder: (_, __, ___) => ProfileSettingsPage(
              onLogout: onLogout,
              onEdit: onEdit,
              onSoon: onSoon,
              accessToken: accessToken,
            ),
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
