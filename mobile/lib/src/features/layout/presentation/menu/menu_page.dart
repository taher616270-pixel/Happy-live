import 'package:general/src/core/base/menu_places.dart';
import 'package:general/src/core/base/menu_refresh.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/layout/presentation/menu/menu_grid_card.dart';
import 'package:general/src/features/layout/presentation/menu/third_card_body.dart';

/// The menu page (القائمة, the "me" tab) of the app on its own: the name and picture (with a way to change the name when a feature
/// offers it), settings, and the fixed places features fill ([MenuActionsSlot] (the notifications bell is one of its
/// actions), [MenuHeaderSlot], [MenuRowsSlot]). A feature that offers a richer page fills [menuPagePlace] and this page
/// is not drawn; it must draw the same three places.
class MenuPage extends StatelessWidget {
  const MenuPage({super.key});

  @override
  Widget build(BuildContext context) {
    return BackgroundImgWidget(
      headerMode: HeaderMode.main,
      child: Scaffold(
        backgroundColor: BackgroundImgWidget.pageFillUnderHeaderBand(
          Colors.transparent,
        ),
        body: SafeArea(
          child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
            bloc: di<FetchUserDataBloc>(),
            buildWhen: (prev, curr) =>
                prev.reqState != curr.reqState ||
                prev.userEntity != curr.userEntity,
            builder: (context, state) {
              // Until the first answer there is nothing to draw: say so, never an empty page.
              final reqState = state.userEntity == null && !_hasAnswer(state.reqState)
                  ? RequestState.loading
                  : state.reqState;
              return RefreshIndicatorWidget(
                onRefresh: refreshMenu,
                child: AppAsyncView(
                  reqState: reqState,
                  title: StringManager.noDataYet,
                  subTitle: '',
                  isLoadingCenter: true,
                  // The retry button shows the loader while it asks again.
                  onTap: () => di<FetchUserDataBloc>()
                      .add(const FetchMyDataEvent(isLoading: true)),
                  // The scaffold body is loose: a bare scroll view shrinks to its content, so a pull below a short menu
                  // hit nothing and never refreshed. The whole page area is the scrollable.
                  child: SizedBox.expand(
                    child: SingleChildScrollView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    child: Padding(
                      padding: context.paddingSymmetric(horizontal: 14),
                      child: Column(
                        children: [
                          SizedBox(height: BackgroundImgWidget.stripInset),
                          AppSpace.md.hBox,
                          _MenuIdentity(data: state.userEntity ?? const MyDataEntity()),
                          const MenuHeaderSlot(),
                          AppSpace.lg.hBox,
                          if (MenuGridCard.tilesIn(context).isNotEmpty) ...[
                            const MenuGridCard(),
                            AppSpace.lg.hBox,
                          ],
                          const ThirdCardBody(),
                          AppSpace.lg.hBox,
                        ],
                      ),
                    ),
                    ),
                  ),
                ),
              );
            },
          ),
        ),
      ),
    );
  }
}

bool _hasAnswer(RequestState s) => s.isError || s.isOffline || s.userBan || s.isEmpty;

class _MenuIdentity extends StatelessWidget {
  const _MenuIdentity({required this.data});

  final MyDataEntity data;

  @override
  Widget build(BuildContext context) {
    return AppProfileHeader(
      name: data.name ?? '',
      image: EndPoints.getImage(data.profile?.image ?? ''),
      trailing: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (Places.entries(userEditPlace).isNotEmpty)
            AppIconButton(
              key: const ValueKey('me_edit_name'),
              onPressed: () => Places.call(userEditPlace, {
                'op': 'sheet',
                'context': context,
                'content': data.name ?? '',
                'isUsername': true,
              }),
              icon: Icons.edit_outlined,
              semanticLabel: StringManager.editName.tr(),
            ),
          const MenuActionsSlot(),
        ],
      ),
    );
  }
}
