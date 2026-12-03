import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';

/// Zujaji (NEXO) home header — app name top-start, go-live (start room) +
/// trophy (ranking) + search top-end. Notifications live in the Chat tab, not
/// here. Go-live is the room feature's `start_live` home action; only the icon
/// and color differ from [BarGamesHeaderBar].
class SlimHeaderBar extends StatelessWidget {
  const SlimHeaderBar({super.key});

  @override
  Widget build(BuildContext context) {
    // The NEXO header sits ON the top-bar band. Its title and icons used to
    // read the PAGE's inks (textPrimary / primary), which a buyer's dark band
    // swallowed whole; [inkOverHeaderBand] hands those exact colours back when
    // no bar was chosen, so the shipped NEXO look is unchanged.
    final ink = ColorManager.inkOverHeaderBand(ColorManager.textPrimary);
    final accent = ColorManager.inkOverHeaderBand(ColorManager.primary);
    return Padding(
      padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w, end: HomeLooksSpace.six.w, top: AppSpace.xs.h),
      child: Row(
        children: [
          Expanded(
            child: TextWidget(
              ConstantsManager.appDisplayName,
              style: context.bodyMedium.bold
                  .size(22)
                  .colorExt(ink),
            ),
          ),
          // Header actions features registered: start a live and the
          // ranking trophy.
          HomeActionsRow(
            color: accent,
            size: 26.h,
            glyphs: {
              // the plus opens the user's own room; the live camera is the broadcast page's (owner 11-29: two icons, two pages)
              'start_live': (color, size) => Padding(
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
                    child: Icon(Icons.add_circle_outline, color: color, size: size),
                  ),
            },
          ),
          IconButton(
            onPressed: () => Navigator.pushNamed(context, Routes.searchScreen),
            icon: Icon(
              Icons.search,
              color: ink,
              size: 26.h,
            ),
          ),
        ],
      ),
    );
  }
}
