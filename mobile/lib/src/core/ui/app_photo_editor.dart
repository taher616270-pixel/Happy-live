import 'package:general/src/core/index.dart';

/// The big round picture of an edit screen with a small camera button on its corner. [child] is the
/// picture itself (a network image, a picked file); the whole block opens [onTap].
class AppPhotoEditor extends StatelessWidget {
  const AppPhotoEditor({
    super.key,
    required this.child,
    required this.semanticLabel,
    this.onTap,
    this.size = 96,
  });

  final Widget child;
  final String semanticLabel;
  final VoidCallback? onTap;
  final double size;

  @override
  Widget build(BuildContext context) {
    final cornerSize = AppSize.iconSm.w + AppSpace.md.w;
    return Semantics(
      button: true,
      label: semanticLabel,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: SizedBox(
          width: size.w,
          height: size.w,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Positioned.fill(
                child: ClipOval(child: child),
              ),
              PositionedDirectional(
                end: 0,
                bottom: 0,
                child: Container(
                  width: cornerSize,
                  height: cornerSize,
                  decoration: BoxDecoration(
                    color: AppRole.accent,
                    shape: BoxShape.circle,
                    border: Border.all(color: AppRole.surface, width: 2),
                  ),
                  child: Icon(Icons.photo_camera_outlined,
                      size: AppSize.iconSm.w, color: AppRole.onAccent),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The wide cover tile of an edit screen: the cover picture ([child], or an empty placeholder) with the
/// [label] and a camera icon over it.
class AppCoverEditor extends StatelessWidget {
  const AppCoverEditor({
    super.key,
    required this.label,
    this.child,
    this.onTap,
    this.height = 120,
  });

  final String label;
  final Widget? child;
  final VoidCallback? onTap;
  final double height;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: height.h,
          width: double.infinity,
          clipBehavior: Clip.antiAlias,
          decoration: BoxDecoration(
            color: AppRole.surface,
            borderRadius: BorderRadius.circular(AppRadius.lg.w),
            border: Border.all(color: AppRole.border),
          ),
          child: Stack(
            fit: StackFit.expand,
            children: [
              if (child != null) child!,
              Center(
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.photo_camera_outlined,
                        size: AppSize.icon.w, color: AppRole.textSecondary),
                    SizedBox(width: AppSpace.sm.w),
                    Text(
                      label,
                      style: context.bodyMedium
                          .size(14)
                          .w500
                          .colorExt(AppRole.textSecondary),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
