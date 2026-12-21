import 'package:package_info_plus/package_info_plus.dart';
import 'package:flutter_widget_from_html_core/flutter_widget_from_html_core.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import '../../../../../core/index.dart';

/// Professional "About Us" screen with real version info, animated logo,
/// and bilingual (Arabic/English) app description.
class AboutUsPage extends StatefulWidget {
  const AboutUsPage({super.key});

  @override
  State<AboutUsPage> createState() => _AboutUsPageState();
}

class _AboutUsPageState extends State<AboutUsPage>
    with SingleTickerProviderStateMixin {
  late AnimationController _controller;
  late Animation<double> _fadeAnimation;
  late Animation<Offset> _slideAnimation;
  String _version = '...';

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(
      duration: const Duration(milliseconds: 800),
      vsync: this,
    );
    _fadeAnimation = CurvedAnimation(
      parent: _controller,
      curve: Curves.easeIn,
    );
    _slideAnimation = Tween<Offset>(
      begin: const Offset(0, 0.1),
      end: Offset.zero,
    ).animate(
      CurvedAnimation(parent: _controller, curve: Curves.easeOutCubic),
    );
    _controller.forward();
    _loadVersion();
  }

  Future<void> _loadVersion() async {
    final info = await PackageInfo.fromPlatform();
    if (mounted) {
      setState(() {
        _version = '${info.version}+${info.buildNumber}';
      });
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    
    return AppScaffold(
      title: StringManager.aboutUs.tr(),
      body: FadeTransition(
        opacity: _fadeAnimation,
        child: SlideTransition(
          position: _slideAnimation,
          child: SingleChildScrollView(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.xxl.w, vertical: AppSpace.xl.h),
            child: Column(
              children: [
                // Animated logo
                TweenAnimationBuilder<double>(
                  tween: Tween(begin: 0.8, end: 1.0),
                  duration: const Duration(milliseconds: 600),
                  curve: Curves.elasticOut,
                  builder: (context, scale, child) {
                    return Transform.scale(
                      scale: scale,
                      child: child,
                    );
                  },
                  child: Container(
                    padding: EdgeInsets.all(AppSpace.xl.w),
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      gradient: LinearGradient(
                        colors: [
                          ColorManager.primary.withValues(alpha: 0.1),
                          ColorManager.primary.withValues(alpha: 0.05),
                        ],
                      ),
                    ),
                    child: Image.asset(
                      AssetsManager.logo,
                      width: 120.w,
                      height: 120.w,
                    ),
                  ),
                ),

                AppSpace.lg.hBox,

                // App name
                TextWidget(
                  ConstantsManager.appDisplayName,
                  isTranslate: false,
                  style: context.bodyLarge
                      .size(28)
                      .bold
                      .colorExt(ColorManager.textPrimary),
                ),

                AppSpace.sm.hBox,

                // Real version from package_info_plus
                Container(
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
                  decoration: BoxDecoration(
                    color: ColorManager.primary.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(AppRadius.lg.r),
                  ),
                  child: TextWidget(
                    StringManager.versionWithValue
                        .tr(namedArgs: {'version': _version}),
                    isTranslate: false,
                    style: context.bodyMedium
                        .size(14)
                        .w600
                        .colorExt(AppRole.accentText),
                  ),
                ),

                AppSpace.xxxl.hBox,

                // App description — admin-managed (bilingual) content from the
                // panel via /config/settings. No brand/client name is hardcoded;
                // when the admin hasn't filled it yet, a neutral empty state is
                // shown instead.
                if (_aboutUsContent().isNotEmpty)
                  _buildInfoCardChild(
                    title: StringManager.aboutTheApp.tr(),
                    icon: Icons.info_outline,
                    child: HtmlWidget(
                      _aboutUsContent(),
                      onTapUrl: (url) async {
                        await Methods.safeLaunchUrl(url);
                        return true;
                      },
                      textStyle: TextStyle(
                        fontSize: 14.sp,
                        height: 1.6,
                        color: ColorManager.secondaryText,
                      ),
                    ),
                  )
                else
                  _buildEmptyState(),

                AppSpace.xxl.hBox,

                // Footer — the brand inside the text is the live one
                // (LocaleKeys.withBrand), never a hardcoded brand.
                Text(
                  StringManager.allRightsReserved
                      .tr(namedArgs: {'year': '${DateTime.now().year}'}),
                  style: TextStyle(
                    fontSize: 12.sp,
                    color: ColorManager.secondaryText,
                  ),
                ),

                AppSpace.sm.hBox,
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// Admin-managed About Us text for the active language, falling back to the
  /// other language if only one is filled. Empty when the admin set neither.
  String _aboutUsContent() =>
      AppLanguage.pickLocalized(RemoteAppConfig.aboutUsAr, RemoteAppConfig.aboutUsEn);

  /// Info card with an icon header and an arbitrary child body
  /// (e.g. HtmlWidget).
  Widget _buildInfoCardChild({
    required String title,
    required IconData icon,
    required Widget child,
  }) {
    return Container(
      width: double.infinity,
      padding: EdgeInsets.all(AppSpace.xl.w),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
        boxShadow: [
          BoxShadow(
            color: AppRole.shadow(0.05),
            blurRadius: 10,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: EdgeInsets.all(AppSpace.sm.w),
                decoration: BoxDecoration(
                  color: ColorManager.primary.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(AppRadius.sm.r),
                ),
                child: Icon(
                  icon,
                  color: AppRole.accentText,
                  size: 20.sp,
                ),
              ),
              AppSpace.md.wBox,
              Expanded(
                child: Text(
                  title,
                  style: TextStyle(
                    fontSize: 16.sp,
                    fontWeight: FontWeight.bold,
                    color: ColorManager.textPrimary,
                  ),
                ),
              ),
            ],
          ),
          AppSpace.md.hBox,
          child,
        ],
      ),
    );
  }

  /// Neutral empty state shown when the admin hasn't filled the About Us
  /// content (both languages empty). Same card styling as the info cards.
  Widget _buildEmptyState() {
    return AppCard(
      padding: EdgeInsets.symmetric(vertical: AppSpace.xxxl.h),
      child: const AppEmptyState(
        icon: Icons.info_outline,
        message: StringManager.contentWillBeAddedSoon,
      ),
    );
  }
}
