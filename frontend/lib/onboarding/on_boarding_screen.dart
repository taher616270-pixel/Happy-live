import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../theme/app_themes.dart';

/// Onboarding 1.0.0 كما في ملف الحزمة: 3 صفحات سحب أفقية، صورة ثم
/// عنوان ثم وصف بعرض 80%، نقاط متمددة أسفل (140 من الأسفل)، وزر
/// بعرض الشاشة أسفل (40): Next في الأوليين وGet Started في الثالثة
/// فيحفظ الإتمام بنفس المفتاح is_skipped_on_boarding وينتقل للترحيب
/// دون رجوع. الحزمة بلا ملف عربي؛ النصوص مفاتيح ترجمة من الأساس
/// وتبقى كما هي، والاسم Happy Live فقط.
abstract final class OnboardingStore {
  static const String _key = 'is_skipped_on_boarding';

  static Future<bool> isDone() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getBool(_key) ?? false;
  }

  static Future<void> markDone() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_key, true);
  }
}

class OnBoardingScreen extends StatefulWidget {
  const OnBoardingScreen({super.key, required this.onDone});
  final VoidCallback onDone;

  @override
  State<OnBoardingScreen> createState() => _OnBoardingScreenState();
}

class _OnBoardingScreenState extends State<OnBoardingScreen> {
  static const List<String> _titles = [
    'Welcome',
    'Make it yours',
    'Stay connected',
  ];
  static const List<String> _subTitles = [
    'Discover what the app has to offer.',
    'Tailor your Happy Live experience around your interests',
    'Connect with people who share your interests.',
  ];
  static const List<String> _images = [
    'assets/onboarding/onboarding1.png',
    'assets/onboarding/onboarding2.webp',
    'assets/onboarding/onboarding3.png',
  ];
  static const List<String> _buttonText = ['Next', 'Next', 'Get Started'];

  final PageController _pageController = PageController();
  int _currentPage = 0;

  @override
  void dispose() {
    _pageController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: HL.background,
      body: Stack(
        alignment: Alignment.topCenter,
        children: [
          Positioned(
            top: 80,
            right: 0,
            left: 0,
            bottom: 0,
            child: PageView.builder(
              itemCount: 3,
              controller: _pageController,
              onPageChanged: (index) =>
                  setState(() => _currentPage = index),
              itemBuilder: (context, index) => Column(
                mainAxisAlignment: MainAxisAlignment.start,
                children: [
                  Image.asset(_images[index], scale: 4),
                  SizedBox(height: index == 0 ? 0 : 34),
                  Text(
                    _titles[index],
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 16,
                        fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 4),
                  SizedBox(
                    width: MediaQuery.sizeOf(context).width * 0.8,
                    child: Text(
                      _subTitles[index],
                      textAlign: TextAlign.center,
                      style: TextStyle(
                          color: HL.text.withValues(alpha: 0.55),
                          fontSize: 15),
                    ),
                  ),
                ],
              ),
            ),
          ),
          Positioned(
            bottom: 140,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                for (var i = 0; i < 3; i++)
                  AnimatedContainer(
                    duration: const Duration(milliseconds: 300),
                    margin: const EdgeInsets.symmetric(horizontal: 3),
                    height: 5,
                    width: i == _currentPage ? 28 : 12,
                    decoration: BoxDecoration(
                      color: i == _currentPage ? HL.primary : HL.borderStrong,
                      borderRadius: BorderRadius.circular(3),
                    ),
                  ),
              ],
            ),
          ),
          Positioned(
            bottom: 40,
            right: 30,
            left: 30,
            child: ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: HL.primary,
                foregroundColor: HL.onPrimary,
                padding: const EdgeInsets.symmetric(vertical: 16),
                shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16)),
              ),
              onPressed: () async {
                if (_currentPage < _titles.length - 1) {
                  await _pageController.nextPage(
                    duration: const Duration(milliseconds: 500),
                    curve: Curves.easeInOut,
                  );
                } else {
                  await OnboardingStore.markDone();
                  widget.onDone();
                }
              },
              child: Text(_buttonText[_currentPage]),
            ),
          ),
        ],
      ),
    );
  }
}
