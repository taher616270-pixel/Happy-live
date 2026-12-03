import 'dart:io';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/first_info/sign_in_prefill.dart';
import 'package:general/src/features/profile/first_info/bloc/add_information_bloc.dart';
import 'package:general/src/features/profile/first_info/first_info_places.dart';
import 'package:general/src/features/profile/profile_strings.dart';

part 'components/form_add_info_body.dart';

/// "Tell us about yourself": the details a new person gives before the app opens. The base opens it when the server says something is missing
/// (`missing`: the names the profile itself listed: `name`, `photo`, `birthday`, `gender`, `country`) and judges again with every my-data answer.
/// Only what is missing is asked.
class AddInformationPage extends StatefulWidget {
  const AddInformationPage({super.key, this.missing = const []});

  final List<String> missing;

  @override
  State<AddInformationPage> createState() => _AddInformationPageState();
}

class _AddInformationPageState extends State<AddInformationPage> {
  SignInPrefill? kThirdPartyEntity;

  Future<void> _prefill() async {
    final type = '${kThirdPartyEntity?.type}';
    for (final method in loginMethods.all) {
      if (method.id != type) continue;
      final prefill = method.profilePrefill?.call(kThirdPartyEntity?.data);
      if (prefill == null) return;
      final name = prefill.name;
      if (name != null) di<AddInformationBloc>().add(UsernameEvent(name: name));
      final photo = prefill.photoUrl;
      if (photo != null) {
        final File image = await Methods().getImageFileFromNetwork(photo);
        di<AddInformationBloc>().add(UserImageEvent(image: image));
      }
      return;
    }
  }

  @override
  void initState() {
    super.initState();
    final bloc = di<AddInformationBloc>();
    kThirdPartyEntity = bloc.state.kThirdPartyEntity;
    if (kThirdPartyEntity != null) {
      _prefill();
    } else if (bloc.state.name.text.isEmpty) {
      final known = (MyDataModel.getInstance().name ?? '').trim();
      if (known.isNotEmpty) bloc.add(UsernameEvent(name: known));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: ColorManager.scaffoldBg,
      body: PopScope(
        canPop: false,
        child: SafeArea(
          child: SingleChildScrollView(
            child: BlocBuilder<AddInformationBloc, AddInformationState>(
              buildWhen: (prev, curr) => prev != curr,
              builder: (__, state) {
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    AppSpace.xxxl.hBox,
                    TextWidget(
                      StringManager.hiTemp.tr(),
                      padding: context.paddingSymmetric(horizontal: 10),
                      style: context.bodyMedium.bold.size(22).colorExt(ColorManager.textPrimary),
                    ),
                    AppSpace.xs.hBox,
                    TextWidget(
                      ProfileStrings.firstInfoIntro.tr(),
                      padding: context.paddingSymmetric(horizontal: 10),
                      textAlign: TextAlign.center,
                      style: context.bodySmall.w500.colorExt(ColorManager.textPrimary).size(14),
                    ),
                    AppSpace.section.hBox,
                    _FormAddInfoBody(state: state, missing: widget.missing),
                  ],
                );
              },
            ),
          ),
        ),
      ),
    );
  }
}
