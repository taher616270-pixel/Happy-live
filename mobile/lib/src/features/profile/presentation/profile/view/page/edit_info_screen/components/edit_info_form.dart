part of '../edit_profile_screen.dart';

Widget _editRow({
  required String title,
  required String subtitle,
  required bool isFlagIcon,
  required Future<void> Function() onTap,
}) => _RowEditInfo(
  isFlagIcon: isFlagIcon,
  title: title,
  onTap: onTap,
  subtitle: subtitle,
);

class EditInfoForm extends StatelessWidget {
  final MyDataEntity data;

  const EditInfoForm({super.key, required this.data});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<EditInformationBloc, EditInformationState>(
      bloc: di<EditInformationBloc>(),
      buildWhen:
          (prev, curr) =>
              prev.image != curr.image ||
              prev.name != curr.name ||
              prev.bio != curr.bio,
      builder: (context, state) {
        return Form(
          key: key,
          child: SingleChildScrollView(
            padding: EdgeInsets.all(AppSpace.lg.w),
            child: Column(
              children: [
                AppPhotoEditor(
                  semanticLabel: ProfileStrings.changeProfilephoto.tr(),
                  onTap: () {
                    di<EditInformationBloc>().add(AssignInformationEvent());
                    showAppOptionsSheet(
                      context,
                      subtitle: ProfileSizeHint.avatar(),
                      options: [
                        AppSheetOption(
                          icon: Icons.photo_camera_outlined,
                          label: StringManager.takePhoto.tr(),
                          onTap:
                              () => di<EditInformationBloc>().add(
                                const PickImageEvent(fromCamera: true),
                              ),
                        ),
                        AppSheetOption(
                          icon: Icons.photo_library_outlined,
                          label: StringManager.selectFromAlbum.tr(),
                          onTap:
                              () => di<EditInformationBloc>().add(
                                const PickImageEvent(fromCamera: false),
                              ),
                        ),
                      ],
                    );
                  },
                  child: PickImageBody(
                    image: data.profile?.image ?? '',
                    name: data.name ?? '',
                    bloc: di<EditInformationBloc>(),
                  ),
                ),
                SizedBox(height: AppSpace.lg.h),
                AppCoverEditor(
                  label: ProfileStrings.changeCover.tr(),
                  onTap:
                      () => context.pushNamedRoute(
                        ProfileRoutes.addMultiPicture,
                        arguments: false,
                      ),
                ),
                SizedBox(height: AppSpace.lg.h),
                AppSection(
                  children: [
                    _RowEditInfo(
                      title: data.name ?? '',
                      subtitle: ProfileStrings.editName.tr(),
                      onTap: () {
                        di<EditInformationBloc>().add(AssignInformationEvent());
                        showAppBottomSheet<void>(
                          context,
                          child: EditInfoScreen(
                            params: EditProfileParameter(
                              content: data.name ?? '',
                              isUsername: true,
                            ),
                          ),
                        );
                      },
                    ),
                    birthdayEditRow(context, _editRow),
                    countryEditRow(context, _editRow),
                    _RowEditInfo(
                      title: data.bio ?? '',
                      subtitle: ProfileStrings.editBio.tr(),
                      onTap: () {
                        di<EditInformationBloc>().add(AssignInformationEvent());
                        showAppBottomSheet<void>(
                          context,
                          child: EditInfoScreen(
                            params: EditProfileParameter(
                              content: data.bio ?? '',
                              isUsername: false,
                            ),
                          ),
                        );
                      },
                    ),
                  ],
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}
