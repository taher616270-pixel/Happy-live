import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/domain/entity/information_agency_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/update_host_agency_data/update_host_agency_data_bloc.dart';

import '../../../../../../../../core/index.dart';

class UpdateHostAgencyScreen extends StatefulWidget {
  const UpdateHostAgencyScreen({super.key, required this.data});

  final InformationAgencyEntity data;

  @override
  State<UpdateHostAgencyScreen> createState() => _UpdateHostAgencyScreenState();
}

class _UpdateHostAgencyScreenState extends State<UpdateHostAgencyScreen> {
  /// the side of the agency picture: a square with the kit's corner ratio (EntityImage's own rule), in its three states
  double get _pictureSide => 110.w;

  late TextEditingController controllerBio;

  late TextEditingController controllerName;

  @override
  void initState() {
    controllerBio = TextEditingController(text: widget.data.bio);
    controllerName = TextEditingController(text: widget.data.name);
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      title: AgencyStrings.updateAgency,
      body: Padding(
        padding: context.paddingAll(16),
        child: BlocConsumer<UpdateHostAgencyDataBloc, UpdateHostAgencyDataState>(
          bloc: di<UpdateHostAgencyDataBloc>(),
          listenWhen: (prev, curr) =>
              prev.requestState != curr.requestState,
          listener: (context, state) {
            if (state.requestState.isError) {
              AppToast.error(context, state.message);
            } else if (state.requestState.isLoaded) {
              AppToast.success(context, StringManager.success);
              Navigator.pop(context);
            }
          },
          buildWhen: (prev, curr) =>
              prev.pathImg != curr.pathImg || prev.imageFile != curr.imageFile || prev.imageBytes != curr.imageBytes,
          builder: (context, state) {
            return Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                16.hBox,
                GestureDetector(
                  onTap: () {
                    di<UpdateHostAgencyDataBloc>().add(const PickImageEvent(
                      ImageSource.gallery,
                    ));
                  },
                  // the agency picture is an entity: a square with the shared corner ratio (owner 11-16), in all three states
                  child: (state.pathImg.isNotEmpty)
                      ? Container(
                          height: _pictureSide,
                          width: _pictureSide,
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(_pictureSide * AppRadius.entityRatio),
                            border: Border.all(
                              color:
                                  AppRole.border,
                            ),
                            image: state.imageBytes != null
                                ? DecorationImage(
                                    fit: BoxFit.cover,
                                    image: MemoryImage(state.imageBytes!),
                                  )
                                : null,
                          ),
                        )
                      : (widget.data.img ?? '').isNotEmpty
                          ? EntityImage(
                              image: widget.data.img ?? '',
                              name: widget.data.name ?? '',
                              size: _pictureSide,
                            )
                          : Container(
                              height: _pictureSide,
                              width: _pictureSide,
                              decoration: BoxDecoration(
                                color: AppRole.border,
                                borderRadius: BorderRadius.circular(_pictureSide * AppRadius.entityRatio),
                              ),
                              child: Icon(
                                Icons.camera_alt,
                                size: 50,
                                color: AppRole.textPrimary,
                              ),
                            ),
                ),
                10.hBox,
                Text(
                  AgencyStrings.agencyAddInfo.tr(),
                  style: context.bodySmall.w600
                      .colorExt(ColorManager.secondaryText),
                ),
                40.hBox, //
                AppTextField.styled(
                  AgencyStrings.agencyAddName.tr(),
                  controller: controllerName,
                  fillColor: AppRole.surfaceSunken,
                ),

                //   16.hBox,
                // AppTextField.styled(
                //   AgencyStrings.agencyAddPhone,
                //   controller: controllerPhone,
                //   // decoration: const InputDecoration(
                //   //   labelText: AgencyStrings.bioLabel.tr(),
                //   //   hintText: AgencyStrings.enterYourBio.tr(),
                //   //   border: OutlineInputBorder(),
                //   // ),
                // ),
                30.hBox,

                AppTextField.styled(
                  AgencyStrings.agencyAddBio.tr(),
                  controller: controllerBio,
                  fillColor: AppRole.surfaceSunken,
                  // decoration: const InputDecoration(
                  //   labelText: AgencyStrings.bioLabel.tr(),
                  //   hintText: AgencyStrings.enterYourBio.tr(),
                  //   border: OutlineInputBorder(),
                  // ),
                ),
                const Spacer(),
                AppButton.styled(
                  onPressed: () {
                    if (controllerName.text.isEmpty) {
                      AppToast.error(context, AgencyStrings.agencyAddName.tr());
                    } else if (controllerBio.text.isEmpty) {
                      AppToast.error(context, AgencyStrings.agencyAddBio.tr());
                    } else if (state.pathImg.isEmpty &&
                        (widget.data.img ?? '').isEmpty) {
                      AppToast.error(context, AgencyStrings.agencyAddImage.tr());
                    } else {
                      di<UpdateHostAgencyDataBloc>().add(
                        UpdateHostAgencyDataEvent(
                          UpdateAgencyParam(
                            name: controllerName.text,
                            bio: controllerBio.text,
                            image: state.imageFile,
                            agencyId: widget.data.id.toString(),
                          ),
                        ),
                      );
                    }
                  },
                  title: StringManager.save.tr(),
                ),
                20.hBox,
              ],
            );
          },
        ),
      ),
    );
  }
}
