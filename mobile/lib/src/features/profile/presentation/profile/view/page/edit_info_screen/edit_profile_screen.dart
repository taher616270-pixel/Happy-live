import 'package:general/src/features/profile/personal_data/country_places.dart';
import 'package:general/src/features/profile/personal_data/personal_data_places.dart';
import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/features/profile/profile_user_fields.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/domain/entities/multi_images_entity.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:general/src/features/profile/presentation/profile/view/page/edit_info_screen/bloc/edit_information/edit_information_bloc.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/profile/edit_profile_parameter.dart';
import 'package:general/src/features/profile/profile_routes.dart';
import 'package:general/src/features/profile/profile_assets.dart';
import 'package:general/src/features/profile/presentation/common/profile_size_hint.dart';

part 'add_multi_picture.dart';

part 'components/edit_info_form.dart';

part 'components/edit_info_screen.dart';

part 'components/edit_profile_body.dart';

part 'components/pick_image_body.dart';

part 'widget/row_edit_info.dart';

class EditProfileScreen extends StatefulWidget {
  const EditProfileScreen({super.key, required this.data});

  final MyDataModel data;

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final EditInformationBloc _bloc = di<EditInformationBloc>();

  @override
  void initState() {
    _bloc.add(AssignInformationEvent());

    ensureCountriesLoaded();
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: ProfileStrings.editProfile.tr(),
      body: BlocListener<EditInformationBloc, EditInformationState>(
        bloc: di<EditInformationBloc>(),
        listener: (context, state) {
          if (state.requestState.isLoaded) {
            di<FetchUserDataBloc>().add(
              const FetchMyDataEvent(isLoading: false),
            );
            AppToast.success(context, state.message);
            di<EditInformationBloc>().add(const InitialStateEvent());
          }

          if (state.requestState.isError) {
            AppToast.error(context, state.message);
          }
        },
        child: BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
          bloc: di<FetchUserDataBloc>(),
          buildWhen:
              (prev, curr) =>
                  prev.reqState != curr.reqState ||
                  prev.userEntity != curr.userEntity,
          builder: (context, state) {
            if (state.reqState.isLoaded) {
              return _EditProfileBody(
                data: state.userEntity ?? const MyDataEntity(),
                blocInfo: _bloc,
              );
            } else {
              return _EditProfileBody(data: widget.data, blocInfo: _bloc);
            }
          },
        ),
      ),
    );
  }
}
