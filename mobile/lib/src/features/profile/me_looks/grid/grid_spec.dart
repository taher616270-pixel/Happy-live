import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_page.dart';
import 'package:general/src/features/profile/me_looks/grid/grid_header.dart';
import 'package:general/src/features/profile/me_looks/grid/grid_menu.dart';
import 'package:general/src/features/profile/me_looks/grid/grid_settings_section.dart';
import 'package:general/src/features/profile/me_looks/me_metrics.dart';

/// The grid look of the "me" tab — its header (with the edit affordance laid over it), its
/// stats row, its shortcut grid and its settings list, on the ThemeData
/// scaffold colour (the page this replaced passed no `backgroundColor` at all,
/// which is what a null here means).
///
/// The screen itself lives once in [MePage]; this file is the whole
/// of what makes this look the grid look. A getter, not a `const`/`final`,
/// for symmetry with the other specs, whose colours are palette-backed.
MePageSpec get gridMeSpec => const MePageSpec(
      buildSlices: _buildSlices,
    );

List<Widget> _buildSlices(BuildContext context, MyDataEntity data) => [
      // Header + edit affordance. The edit button sits at the
      // top-left (after the Spacer, far end in RTL) and only on
      // the user's OWN profile — which the "me" tab always is —
      // mirroring the visitor profile page pattern.
      Stack(
        children: [
          GridProfileHeader(
            data: data,
          ),
          Positioned(
            top: 8.h,
            left: 8.w,
            right: 8.w,
            child: Row(
              children: [
                const Spacer(),
                InkWell(
                  onTap: () => PlaceActions.fire('user.edit', {'op': 'page', 'context': context}),
                  borderRadius: BorderRadius.circular(MeRadius.twenty.r),
                  child: Container(
                    padding: EdgeInsets.all(MeSpace.six.r),
                    decoration: BoxDecoration(
                      color: AppRole.coverScrim,
                      shape: BoxShape.circle,
                    ),
                    child: Icon(
                      Icons.edit,
                      color: AppRole.onDark,
                      size: 20.sp,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
      GridStatsRow(
        data: data,
      ),
      // Unified menu section: shortcut icon grid with the coins
      // balance nested into its top-right L-notch (diamonds card
      // removed; diamonds remain reachable inside the coins
      // screen tabs).
      GridMenuGrid(
        data: data,
      ),
      const GridSettingsSection(),
    ];
