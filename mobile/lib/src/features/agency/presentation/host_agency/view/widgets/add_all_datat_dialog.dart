import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/agency_strings.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/information_agency_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/manager_information_agency/information_agency_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/update_host_agency_data/update_host_agency_data_bloc.dart';

class AddAllDataDialog extends StatefulWidget {
  const AddAllDataDialog({super.key, required this.data});

  final InformationAgencyEntity data;

  @override
  State<AddAllDataDialog> createState() => _AddAllDataDialogState();
}

class _AddAllDataDialogState extends State<AddAllDataDialog> {
  /// the side of the agency picture: a square with the kit's corner ratio (EntityImage's own rule), in its three states
  double get _pictureSide => 80.w;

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
    return Dialog(
      shape: RoundedRectangleBorder(
        borderRadius: 12.radius,
      ),
      child: Padding(
        padding: context.paddingAll(16),
        child:
            BlocConsumer<UpdateHostAgencyDataBloc, UpdateHostAgencyDataState>(
          bloc: di<UpdateHostAgencyDataBloc>(),
          listener: (context, state) {
            if (state.requestState.isError) {
              AppToast.error(context, state.message);
            } else if (state.requestState.isLoaded) {
              AppToast.success(context, StringManager.success);
              Navigator.pop(context);
            }
          },
          builder: (context, state) {
            return SingleChildScrollView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Align(
                    alignment: AlignmentDirectional.topEnd,
                    child: IconButton(
                      // closes this window only: the Agency Center under it says what is missing and opens it again (Dina 11-21:
                      // it went to the first page and dropped the Agency Center)
                      onPressed: () => Navigator.pop(context),
                      icon: Icon(
                        Icons.close,
                        color: AppRole.textPrimary,
                      ),
                    ),
                  ),
                  Text(AgencyStrings.agencyAddInfo.tr(),
                      style: context.bodyMedium.size(18).bold),
                  16.hBox,
                  InkWell(
                    overlayColor: WidgetStateColor.transparent,
                    onTap: () {
                      di<UpdateHostAgencyDataBloc>().add(const PickImageEvent(
                        ImageSource.gallery,
                      ));
                    },
                    child: (state.pathImg.isNotEmpty)
                        // the agency picture is an entity: a square with the shared corner ratio (owner 11-16), in all three states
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
                                  size: 30,
                                  color: AppRole.danger,
                                ),
                              ),
                  ),

                  16.hBox, //
                  AppTextField.styled(
                    AgencyStrings.agencyAddName.tr(),
                    controller: controllerName,
                  ),
                  16.hBox,

                  AppTextField.styled(
                    AgencyStrings.agencyAddBio.tr(),
                    controller: controllerBio,
                  ),
                  16.hBox, // Save Button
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
                    isLoading: di<InformationAgencyBloc>()
                            .state
                            .requestState
                            .isLoading ||
                        di<UpdateHostAgencyDataBloc>()
                            .state
                            .requestState
                            .isLoading,
                  ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }
}

void showCustomDialog(BuildContext context, InformationAgencyEntity data) {
  AppDialog.open(
    context: context,
    builder: (context) {
      return AddAllDataDialog(
        data: data,
      );
    },
  );
}
