part of 'package:general/src/features/profile/first_info/view/add_information_page.dart';

class _FormAddInfoBody extends StatelessWidget {
  const _FormAddInfoBody({required this.state, required this.missing});

  final AddInformationState state;

  /// What the server lists as still missing: only these fields are asked (the name is always shown, filled with what is known).
  final List<String> missing;

  /// An empty list here means the server's list never reached this screen
  /// (a direct route entry before my-data answered), not that nothing is
  /// missing: the gate opens this screen only while something is. Ask for
  /// every field then, as the full form does, instead of the name alone.
  bool _asks(String field) =>
      missing.isEmpty || missing.contains(field);

  @override
  Widget build(BuildContext context) {
    return Form(
      key: state.formKey,
      child: Padding(
        padding: context.paddingSymmetric(horizontal: 20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (_asks('photo')) ...[
              Align(alignment: Alignment.center, child: _PhotoField(image: state.image)),
              AppSpace.xl.hBox,
            ],
            AppSpace.xs.hBox,
            AppTextField.styled(
              label: TextWidget(
                ProfileStrings.firstInfoFullName.tr(),
                style: context.bodyLarge.colorExt(
                  ColorManager.secondaryText,
                ),
              ),
              border: const UnderlineInputBorder(
                borderSide:
                BorderSide(color: ColorManager.transparent),
              ),
              enabledBorder: UnderlineInputBorder(
                borderSide: BorderSide(color: ColorManager.cardBorderColor),
              ),
              focusedBorder: UnderlineInputBorder(
                borderSide: BorderSide(color: AppRole.actionInk),
              ),
              errorBorder: InputBorder.none,
              ProfileStrings.firstInfoFullName.tr(),
              controller: state.name,
              validator: (value) {
                if (value == null || value.isEmpty) {
                  return ProfileStrings.firstInfoRequiredField.tr();
                }
                return null;
              },
            ),
            if (_asks('gender')) ...[
              AppSpace.xxxl.hBox,
              AppSelectField<String>(
                label: ProfileStrings.firstInfoGender.tr(),
                hint: ProfileStrings.firstInfoSelectGender.tr(),
                value: state.gender.text.isEmpty ? null : state.gender.text,
                options: [
                  AppSelectOption(
                    value: AddInformationState.male,
                    label: ProfileStrings.firstInfoMale.tr(),
                  ),
                  AppSelectOption(
                    value: AddInformationState.female,
                    label: ProfileStrings.firstInfoFemale.tr(),
                  ),
                ],
                onChanged: (value) => context
                    .read<AddInformationBloc>()
                    .add(SelectedGenderEvent(gender: value)),
              ),
            ],
            AppSpace.xl.hBox,
            ..._extraFields(context),
            AppSpace.hero.hBox,
            Align(
              alignment: Alignment.center,
              child: AppButton(
                label: ProfileStrings.firstInfoSubmit.tr(),
                onPressed: () {
                  final extraError = _extraFieldsError();
                  if (state.name.text.trim().isEmpty) {
                    AppToast.error(context, ProfileStrings.firstInfoEnterFullName.tr());
                  } else if (_asks('gender') && state.gender.text.isEmpty) {
                    AppToast.error(context, ProfileStrings.firstInfoSelectGender.tr());
                  } else if (extraError != null) {
                    AppToast.error(context, extraError.tr());
                  } else {
                    context
                        .read<AddInformationBloc>()
                        .add(AddInformationEvent(context: context));
                  }
                },
                isLoading: state.requestState.isLoading,
                expand: false,
              ),
            ),
            // The back button is closed on this screen: the base frame around it carries the sign-out.
            AppSpace.xl.hBox,
          ],
        ),
      ),
    );
  }

  /// The entries of the `add_info.fields` place whose field is missing (`birthday`, `country`): each gets the typed `values`,
  /// `set`, and `errors`: the server refusals of the last save (field name to messages).
  Iterable<PlaceEntry> _askedEntries() => Places.entries(profileInfoFieldsPlace).where((entry) => _asks(entry.id));

  List<Widget> _extraFields(BuildContext context) => [
        for (final entry in _askedEntries())
          if (entry.get<PlaceWidgetBuilder>('builder') case final builder?) ...[
            builder(context, {
              'values': state.extraFields,
              'errors': state.fieldErrors,
              'set': (String key, String? value) => context
                  .read<AddInformationBloc>()
                  .add(ExtraFieldEvent(key: key, fieldValue: value)),
            }),
            AppSpace.xl.hBox,
          ],
      ];

  /// The first message key a feature check (values -> message key or null) refuses the form with.
  String? _extraFieldsError() {
    for (final entry in _askedEntries()) {
      final message = entry
          .get<String? Function(Map<String, String>)>('check')
          ?.call(state.extraFields);
      if (message != null) return message;
    }
    return null;
  }
}

/// The own picture of the person: a round tile that opens the camera or the album. Required while the server lists `photo` as missing.
class _PhotoField extends StatelessWidget {
  const _PhotoField({required this.image});

  final XFile? image;

  Future<void> _pick(BuildContext context, ImageSource source) async {
    final picked = await Methods.pickImageSafely(ImagePicker(), source: source, imageQuality: 85);
    if (picked == null || !context.mounted) return;
    final compressed = await Methods().compressFile(xFile: picked);
    if (!context.mounted) return;
    context.read<AddInformationBloc>().add(UserImageEvent(image: compressed));
  }

  @override
  Widget build(BuildContext context) {
    return Semantics(
      label: ProfileStrings.changeProfilephoto.tr(),
      button: true,
      child: GestureDetector(
        key: const ValueKey('first_info_photo'),
        onTap: () => showAppOptionsSheet(
          context,
          options: [
            AppSheetOption(
              icon: Icons.photo_camera_outlined,
              label: ProfileStrings.firstInfoTakePhoto.tr(),
              onTap: () => _pick(context, ImageSource.camera),
            ),
            AppSheetOption(
              icon: Icons.photo_library_outlined,
              label: ProfileStrings.firstInfoSelectFromAlbum.tr(),
              onTap: () => _pick(context, ImageSource.gallery),
            ),
          ],
        ),
        child: Container(
          width: 110.w,
          height: 110.w,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: ColorManager.surfaceCardColor,
            border: Border.all(color: ColorManager.cardBorderColor),
            image: image == null
                ? null
                : DecorationImage(
                    image: kIsWeb ? NetworkImage(image!.path) : FileImage(File(image!.path)),
                    fit: BoxFit.cover),
          ),
          child: image == null ? Icon(Icons.add_a_photo_outlined, color: AppRole.actionInk, size: 32.sp) : null,
        ),
      ),
    );
  }
}
