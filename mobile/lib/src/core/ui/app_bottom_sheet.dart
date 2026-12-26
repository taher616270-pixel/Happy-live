import 'package:general/src/core/index.dart';

/// True while a sheet opened by [showAppBottomSheet] is on screen.
bool isDialogOpen = false;

/// The one bottom sheet: a surface with rounded top corners, a drag handle, an
/// optional [title], the keyboard inset and the safe area handled. Returns what
/// the sheet pops. [bare] shows [child] as it is on a transparent sheet, for a
/// caller that draws its own card (a floating panel, a full-height page).
Future<T?> showAppBottomSheet<T>(
  BuildContext context, {
  required Widget child,
  String? title,
  double? height,
  bool dismissible = true,
  bool bare = false,

  /// False for a sheet whose own content scrolls: the sheet's drag recogniser
  /// otherwise wins the gesture arena over the inner scrollable (mouse drag on
  /// web especially), so the content can neither scroll nor be reached.
  /// Barrier tap still dismisses.
  bool enableDrag = true,
  Color? barrierColor,
}) {
  // Over a scene (a call screen, a broadcast screen, a reel) the sheet is the scene's dark one, whatever look the user is in; over a page it is the page's.
  final scene = AppScene.over(context);
  final spec = scene ? SheetSceneSpec.of() : null;
  final opened = showModalBottomSheet<T>(
    context: context,
    isScrollControlled: true,
    useSafeArea: bare,
    isDismissible: dismissible,
    enableDrag: dismissible && enableDrag,
    backgroundColor: ColorManager.transparent,
    barrierColor: barrierColor ?? spec?.barrier,
    builder: (sheetContext) {
      if (bare) {
        // A sheet opened from inside this one is over the scene too.
        return SizedBox(height: height, child: scene ? AppScene(child: child) : child);
      }
      return AppBottomSheet(title: title, height: height, scene: spec, child: child);
    },
  );
  // After the route is pushed: a context with no navigator throws above and nothing is left switched on. The sheet builds on the next frame.
  isDialogOpen = true;
  if (scene && !bare) AppThemeMode.sceneSheetOpened();
  return opened.whenComplete(() {
    isDialogOpen = false;
    if (scene && !bare) AppThemeMode.sceneSheetClosed();
  });
}

/// The sheet body drawn by [showAppBottomSheet].
class AppBottomSheet extends StatelessWidget {
  const AppBottomSheet({
    super.key,
    required this.child,
    this.title,
    this.height,
    this.scene,
  });

  final Widget child;
  final String? title;
  final double? height;

  /// How the sheet is drawn over a scene; null is a sheet over a page.
  final SheetSceneSpec? scene;

  @override
  Widget build(BuildContext context) {
    final scene = this.scene;
    final media = MediaQuery.of(context);
    return Padding(
      padding: EdgeInsets.only(bottom: media.viewInsets.bottom),
      child: Container(
        height: height,
        constraints: BoxConstraints(maxHeight: media.size.height * 0.9),
        decoration: BoxDecoration(
          color: scene?.fill ?? AppRole.surface,
          borderRadius: BorderRadius.vertical(
            top: Radius.circular((scene?.radius ?? AppRadius.sheet).r),
          ),
        ),
        child: SafeArea(
          top: false,
          child: Column(
            mainAxisSize: height == null ? MainAxisSize.min : MainAxisSize.max,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (scene?.handle ?? true) ...[
                AppSpace.sm.hBox,
                Center(
                  child: Container(
                    width: 40.w,
                    height: 4.h,
                    decoration: BoxDecoration(
                      color: AppRole.borderStrong,
                      borderRadius: BorderRadius.circular(AppRadius.full),
                    ),
                  ),
                ),
              ],
              if (title != null && (scene?.header ?? true)) ...[
                AppSpace.md.hBox,
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
                  child: TextWidget(
                    title!,
                    textAlign: TextAlign.center,
                    style: context.titleLarge.w600.colorExt(AppRole.textPrimary),
                  ),
                ),
              ],
              AppSpace.md.hBox,
              height == null ? Flexible(child: child) : Expanded(child: child),
            ],
          ),
        ),
      ),
    );
  }
}

/// One choice of [showAppOptionsSheet].
class AppSheetOption {
  const AppSheetOption({
    required this.icon,
    required this.label,
    required this.onTap,
    this.danger = false,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool danger;
}

/// A bottom sheet of plain choices (take a photo, pick from the album, delete): each is a kit row with an
/// icon; picking one closes the sheet and then runs its action. [subtitle], when given, is a small
/// quiet line between the title and the choices; numbers inside it (`1080x890`) keep their order in
/// a right-to-left sentence.
Future<void> showAppOptionsSheet(
  BuildContext context, {
  required List<AppSheetOption> options,
  String? title,
  String? subtitle,
}) {
  return showAppBottomSheet<void>(
    context,
    title: title,
    child: Padding(
      padding: EdgeInsets.only(bottom: AppSpace.md.h),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (subtitle != null)
            Padding(
              padding: EdgeInsetsDirectional.only(
                start: AppSpace.lg.w,
                end: AppSpace.lg.w,
                bottom: AppSpace.sm.h,
              ),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  isolateNumbers(subtitle),
                  key: const ValueKey('app_sheet_subtitle'),
                  style: context.bodySmall.colorExt(AppRole.textSecondary),
                ),
              ),
            ),
          for (final option in options)
            // The sheet's own context closes the sheet: the caller's [context] may be out of the tree by now (a row under
            // live messages), and a lookup from it throws and drops the action.
            Builder(
              builder: (sheetContext) => AppListRow(
                icon: option.icon,
                title: option.label,
                danger: option.danger,
                onTap: () {
                  Navigator.pop(sheetContext);
                  option.onTap();
                },
              ),
            ),
        ],
      ),
    ),
  );
}

/// [text] with every number (`1080x890`, `3.5`, `10:30`) wrapped in left-to-right isolates, so inside a
/// right-to-left sentence the digits and their separators keep the order they were written in.
String isolateNumbers(String text) => text.replaceAllMapped(
      RegExp(r'\d+(?:[\u00D7xX.,:/\-]\d+)*'),
      (m) => '\u2066${m[0]}\u2069',
    );
