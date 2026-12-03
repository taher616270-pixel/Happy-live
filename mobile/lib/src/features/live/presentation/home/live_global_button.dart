import 'package:general/src/core/index.dart';
import 'package:general/src/core/ui/app_text.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/home/live_country_list.dart';

/// "Global" of the broadcast page, at the end of the header row (the same place the voice rooms' home has its region): a globe, the word and an arrow. A tap opens the countries that have a
/// stream on air from the top, the same way the rooms' sheet comes ([LiveCountryList] as a sheet); a country opens that country's streams.
class LiveGlobalButton extends StatelessWidget {
  const LiveGlobalButton({super.key, required this.ink});

  final Color ink;

  static Future<void> open(BuildContext context) => showGeneralDialog<void>(
        context: context,
        barrierLabel: LiveStrings.global.tr(),
        barrierDismissible: true,
        barrierColor: AppRole.shadow(138 / 255),
        transitionDuration: const Duration(milliseconds: 220),
        pageBuilder: (context, _, __) => Align(
          alignment: Alignment.topCenter,
          child: SafeArea(bottom: false, child: Material(type: MaterialType.transparency, child: const LiveCountryList())),
        ),
        transitionBuilder: (context, animation, _, child) => SlideTransition(
          position: Tween<Offset>(begin: const Offset(0, -1), end: Offset.zero).animate(CurvedAnimation(parent: animation, curve: Curves.easeOutCubic)),
          child: child,
        ),
      );

  @override
  Widget build(BuildContext context) => Semantics(
        button: true,
        child: InkWell(
          key: const ValueKey('live_global'),
          borderRadius: BorderRadius.circular(AppSpace.xl.r),
          onTap: () => open(context),
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w, vertical: AppSpace.sm.h),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.public, color: ink, size: 20.h),
                SizedBox(width: AppSpace.xs.w),
                Text(LiveStrings.global.tr(), maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.caption(context, color: ink)),
                Icon(Icons.arrow_drop_down, color: ink, size: 18.h),
              ],
            ),
          ),
        ),
      );
}
