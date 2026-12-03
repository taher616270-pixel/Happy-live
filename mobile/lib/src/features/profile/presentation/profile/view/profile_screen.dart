import 'package:general/src/features/profile/profile_reads.dart';
import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/core/base/menu_places.dart';
import 'package:general/src/core/base/menu_refresh.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/presentation/common/profile_avatar_overlay_metrics.dart';
import 'package:general/src/features/profile/presentation/common/profile_identity_subject.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/profile/presentation/profile/view/widgets/f_f_f_body.dart';
import 'package:general/src/features/layout/presentation/menu/menu_grid_card.dart';
import 'package:general/src/features/layout/presentation/menu/third_card_body.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

part 'components/colum_info_body.dart';
part 'components/icon_and_title_body.dart';
part 'components/profile_body.dart';
part 'widgets/second_card_body.dart';
part 'widgets/user_info_bar.dart';

class ProfilePage extends StatefulWidget {
  const ProfilePage({super.key});

  @override
  State<ProfilePage> createState() => _ProfilePageState();
}

class _ProfilePageState extends State<ProfilePage> {
  @override
  Widget build(BuildContext context) {
    return BackgroundImgWidget(
      headerMode: HeaderMode.main,
      child: Scaffold(
        backgroundColor: BackgroundImgWidget.pageFillUnderHeaderBand(
          ColorManager.transparent,
        ),
        body: SafeArea(
          child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
            bloc: di<FetchUserDataBloc>(),
            buildWhen:
                (prev, curr) =>
                    prev.reqState != curr.reqState ||
                    prev.userEntity != curr.userEntity,
            builder: (context, state) {
              return RefreshIndicatorWidget(
                onRefresh: refreshMenu,
                child: AppAsyncView(
                  reqState: state.reqState,
                  title: "",
                  subTitle: "",
                  onTap:
                      () => di<FetchUserDataBloc>().add(
                        const FetchMyDataEvent(isLoading: false),
                      ),
                  // Fills the page: the pull works under a short body too, not only over its content.
                  child: SizedBox.expand(
                    child: SingleChildScrollView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      child: _ProfileBody(
                        data: state.userEntity ?? const MyDataEntity(),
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
