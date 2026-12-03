import 'package:smooth_page_indicator/smooth_page_indicator.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/onboarding/onboarding_assets.dart';
import 'package:general/src/features/onboarding/onboarding_routes.dart';
import 'package:general/src/features/onboarding/onboarding_store.dart';
import 'package:general/src/features/onboarding/onboarding_strings.dart';

class OnBoardingScreen extends StatefulWidget {
  const OnBoardingScreen({super.key});

  @override
  State<OnBoardingScreen> createState() => OnBoardingScreenState();
}

class OnBoardingScreenState extends State<OnBoardingScreen> {
  final List<String> titles = [
    OnboardingStrings.title1.tr(),
    OnboardingStrings.title2.tr(),
    OnboardingStrings.title3.tr(),
  ];
  final List<String> subTitles = [
    OnboardingStrings.subtitle1.tr(),
    OnboardingStrings.subtitle2.tr(),
    OnboardingStrings.subtitle3.tr(),
  ];
  final List<String> images = [
    OnboardingAssets.page1,
    OnboardingAssets.page2,
    OnboardingAssets.page3,
  ];
  final List<String> buttonText = [
    StringManager.next.tr(),
    StringManager.next.tr(),
    StringManager.getStarted.tr(),
  ];

  int currentPage = 0;
  final PageController pageController = PageController();

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: ColorManager.scaffoldBg,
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
              onPageChanged: (index) {
                setState(() {
                  currentPage = index;
                });
              },
              itemBuilder: (context, index) {
                return _OnBoardingBody(
                  image: images[index],
                  title: titles[index],
                  subTitle: subTitles[index],
                  index: index,
                  pageController: pageController,
                );
              },
              pageSnapping: true,
              scrollDirection: Axis.horizontal,
              controller: pageController,
            ),
          ),
          Positioned(
            bottom: 140.h,
            child: SmoothPageIndicator(
              controller: pageController,
              count: 3,
              effect: ExpandingDotsEffect(
                dotHeight: 5,
                dotWidth: 12,
                activeDotColor: AppRole.primaryEdge,
                dotColor: AppRole.borderStrong,
              ),
            ),
          ),
          Positioned(
            bottom: 40.h,
            right: 30.w,
            left: 30.w,
            child: AppButton(
              label: buttonText[currentPage],
              onPressed: () async {
                if (currentPage < titles.length - 1) {
                  pageController.nextPage(
                    duration: const Duration(milliseconds: 500),
                    curve: Curves.easeInOut,
                  );
                } else {
                  await OnboardingStore.markDone();
                  if (!context.mounted) return;
                  Navigator.pushNamedAndRemoveUntil(
                      context, Routes.welcome, (_) => false);
                }
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _OnBoardingBody extends StatelessWidget {
  final int index;
  final String title;
  final String subTitle;
  final String image;
  final PageController pageController;

  const _OnBoardingBody({
    required this.index,
    required this.title,
    required this.subTitle,
    required this.image,
    required this.pageController,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      color: ColorManager.scaffoldBg,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.start,
        children: [
          Image.asset(
            image,
            scale: 4,
          ),
          index == 0 ? 0.hBox : 34.0.hBox,
          Text(
            title,
            style: context.bodyMedium
                .size(16)
                .colorExt(ColorManager.textPrimary)
                .w700,
          ),
          4.hBox,
          SizedBox(
            width: ScreenUtil().screenWidth * 0.8,
            child: Text(
              subTitle,
              style: context.bodyMedium
                  .size(15)
                  .colorExt(ColorManager.textPrimary.withValues(alpha: 0.55)),
              textAlign: TextAlign.center,
            ),
          ),
        ],
      ),
    );
  }
}
