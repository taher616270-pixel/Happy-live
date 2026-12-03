import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/app_settings/remote_app_config.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/layout/presentation/menu/list_tile_body.dart';
import 'package:general/src/features/setting/setting_assets.dart';
import 'package:general/src/features/layout/presentation/menu/menu_rows_slot.dart';
import 'package:general/src/features/layout/presentation/menu/profile_card.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class ThirdCardBody extends StatelessWidget {
  const ThirdCardBody({
    super.key,
    this.beforeRows = const [],
    this.afterRows = const [],
  });

  /// Ids of rows the hosting screen draws itself: entries placed before / after them are drawn here.
  final List<String> beforeRows;
  final List<String> afterRows;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
      bloc: di<FetchUserDataBloc>(),
      buildWhen: (prev, curr) => prev.userEntity != curr.userEntity,
      builder: (context, state) {
        return ProfileCard(
          child: Column(
            children: [
              for (final row in beforeRows) MenuRowsSlot(spot: ProfileMenuSpot.before(row), shape: ProfileMenuShape.list, divided: true),
              const MenuRowsSlot(gapAfterEach: false, divided: true, shape: ProfileMenuShape.list),
              for (final row in afterRows) MenuRowsSlot(spot: ProfileMenuSpot.after(row), shape: ProfileMenuShape.list, divided: true),
              if (RemoteAppConfig.kitLibraryEnabled) ...[
                ListTileBody(
                  icon: Icons.widgets_outlined,
                  title: StringManager.kitLibrary.tr(),
                  onTap: () => Navigator.pushNamed(context, Routes.kitLibrary),
                ),
                AppDivider(indent: AppSpace.lg.w),
              ],
              ListTileBody(
                iconBuilder: (_) => Image.asset(SettingAssets.settings, width: ListTileBody.iconSide.w, height: ListTileBody.iconSide.w, fit: BoxFit.contain),
                title: StringManager.settings.tr(),
                onTap: () =>
                    Navigator.pushNamed(context, Routes.settingsScreen),
              ),
            ],
          ),
        );
      },
    );
  }
}
