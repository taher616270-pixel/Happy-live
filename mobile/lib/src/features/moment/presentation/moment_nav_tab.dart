import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/moment_assets.dart';
import 'package:general/src/features/moment/moment_config.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_bloc/moment_bloc.dart';
import 'package:general/src/features/moment/presentation/bloc/moment_bloc/moment_event.dart';
import 'package:general/src/features/moment/presentation/view/moment_page.dart';

/// The moments tab of the bottom bar, shown only when
/// the panel's moments switch is on.
final NavTab momentNavTab = NavTab(
  id: 'moment',
  order: 5,
  feature: 'moments',
  labelKey: MomentStrings.profileTabMoments,
  isAvailable: () => momentEnabled.value,
  pageBuilder: (_) => const MomentPage(),
  iconBuilder: (_, {required active}) => NavBarIcon(
    tabIndex: 3,
    isSelected: active,
    fixedImageAsset: MomentAssets.moment,
    size: 28.5.h,
  ),
  onEntered: enterMomentTab,
);

/// The tab became current: load the feed once. [bloc] is a seam for tests.
void enterMomentTab([MomentBloc? bloc]) {
  final b = bloc ?? di<MomentBloc>();
  if (!b.state.reqState.isLoaded) b.add(const FetchMomentData());
}
