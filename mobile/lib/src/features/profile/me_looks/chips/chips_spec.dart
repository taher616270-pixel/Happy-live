import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_page.dart';
import 'package:general/src/features/profile/me_looks/chips/chips_header.dart';
import 'package:general/src/features/profile/me_looks/chips/chips_quick_grid.dart';
import 'package:general/src/features/profile/me_looks/chips/chips_menu_list.dart';

/// The chips look of the "me" tab — its header, stats row, quick grid and flat menu
/// list on the blush scaffold, per the design brief. It carries no edit
/// affordance over the header; the header owns its own.
///
/// The screen itself lives once in [MePage]; this file is the whole
/// of what makes this look the chips look. A getter for symmetry with the
/// other specs, whose colours are palette-backed.
MePageSpec get chipsMeSpec => MePageSpec(
      buildSlices: _buildSlices,
      scaffoldBackgroundColor: ColorManager.background,
    );

List<Widget> _buildSlices(BuildContext context, MyDataEntity data) => [
      ChipsProfileHeader(
        data: data,
      ),
      ChipsStatsRow(
        data: data,
      ),
      ChipsQuickGrid(
        data: data,
      ),
      ChipsMenuList(
        data: data,
      ),
    ];
