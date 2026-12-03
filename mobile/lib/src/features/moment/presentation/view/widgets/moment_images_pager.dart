import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/domain/entities/moment_entity.dart';

/// The pictures of one moment, swiped sideways one at a time, with the dots under them and the "2/5" counter on the corner. A moment of one picture
/// shows no dots and no counter. A tap on a picture reports its index so the caller opens the viewer there.
class MomentImagesPager extends StatefulWidget {
  const MomentImagesPager({
    super.key,
    required this.images,
    required this.onOpen,
    this.urlOf,
    this.height,
    this.radius = 0,
  });

  final List<ImageModel> images;
  final void Function(int index) onOpen;

  /// Turns a stored name into the address to load; the default is the stored value as it is.
  final String Function(ImageModel image)? urlOf;

  /// A fixed height, or null to fill whatever the parent gives (the feed card sizes it by aspect ratio).
  final double? height;
  final double radius;

  @override
  State<MomentImagesPager> createState() => _MomentImagesPagerState();
}

class _MomentImagesPagerState extends State<MomentImagesPager> {
  final PageController _controller = PageController();
  int _page = 0;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Widget _pill(Widget child, {required Key key}) => Container(
    key: key,
    padding: EdgeInsets.symmetric(
      horizontal: AppSpace.sm.w,
      vertical: AppSpace.xs.h,
    ),
    decoration: BoxDecoration(
      color: AppRole.shadow(0.6),
      borderRadius: BorderRadius.circular(AppRadius.full),
    ),
    child: child,
  );

  @override
  Widget build(BuildContext context) {
    final images = widget.images;
    final pager = Stack(
      fit: StackFit.expand,
      children: [
        PageView.builder(
          key: const ValueKey('moment_images_pager'),
          controller: _controller,
          itemCount: images.length,
          onPageChanged: (i) => setState(() => _page = i),
          itemBuilder: (context, i) {
            final image = images[i];
            return GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTap: () => widget.onOpen(i),
              child: ImageViewWidget(
                key: ValueKey('${image.image}#$i'),
                url: widget.urlOf?.call(image) ?? image.image,
                isLocal: image.isLocal,
                boxFit: BoxFit.cover,
              ),
            );
          },
        ),
        if (images.length > 1) ...[
          PositionedDirectional(
            top: AppSpace.sm.h,
            end: AppSpace.sm.w,
            child: IgnorePointer(
              child: _pill(
                key: const ValueKey('moment_images_counter'),
                Text(
                  '${_page + 1}/${images.length}',
                  style: AppText.caption(context, color: AppRole.onDark).w700,
                ),
              ),
            ),
          ),
          PositionedDirectional(
            bottom: AppSpace.sm.h,
            start: 0,
            end: 0,
            child: IgnorePointer(
              child: Row(
                key: const ValueKey('moment_images_dots'),
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  for (var i = 0; i < images.length; i++)
                    AnimatedContainer(
                      duration: const Duration(milliseconds: 150),
                      margin: EdgeInsets.symmetric(
                        horizontal: AppSpace.xs.w / 2,
                      ),
                      width: AppSpace.sm.w,
                      height: AppSpace.sm.w,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        color:
                            i == _page
                                ? AppRole.onDark
                                : AppRole.onDark.withValues(alpha: 0.5),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ],
    );
    final clipped =
        widget.radius > 0
            ? ClipRRect(
              borderRadius: BorderRadius.circular(widget.radius),
              child: pager,
            )
            : pager;
    return widget.height == null
        ? clipped
        : SizedBox(
          height: widget.height,
          width: double.infinity,
          child: clipped,
        );
  }
}
