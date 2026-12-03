import 'package:general/src/core/base/typed_text_check.dart';
import 'package:general/src/features/moment/moment_strings.dart';
import 'package:general/src/features/moment/moment_assets.dart';
import 'dart:io';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/view/component/moment_header_pill.dart';
import '../../../../../../core/index.dart';

import 'custom_emoji_picker.dart';

part 'pick_moment_image.dart';

class AddMomentScreen extends StatefulWidget {
  const AddMomentScreen({super.key});

  @override
  State<AddMomentScreen> createState() => _AddMomentScreenState();
}

class _AddMomentScreenState extends State<AddMomentScreen> {
  late TextEditingController createMomentController = TextEditingController();
  @override
  void initState() {
    di<MomentBloc>().add(const RemovePickedImageEvent());
    di<MomentBloc>().add(const ShowEmojiPickerEvent(showEmoji: false));
    createMomentController = TextEditingController();
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<MomentBloc, MomentStates>(
      bloc: di<MomentBloc>(),
      listener: (context, state) {
        if (state.addMomentReqState.isLoading) {
          AppToast.show(context, '', tone: AppToastTone.success, loading: true);
        } else if (state.addMomentReqState.isLoaded) {
          AppToast.success(context, state.addMomentMessage);
          Navigator.pop(context);
          return;
        } else if (state.addMomentReqState.isError) {
          AppToast.error(context, state.addMomentMessage);
          return;
        }
      },
      builder: (context, momentState) {
        return GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () {
            if (momentState.showEmoji) {
              di<MomentBloc>()
                  .add(const ShowEmojiPickerEvent(showEmoji: false));
            }
            FocusScope.of(context).unfocus();
          },
          child: AppScaffold(
            backgroundColor: ColorManager.scaffoldBg,
            appBar: AppBarWidget(
              title: MomentStrings.postUpdates.tr(),
              actions: [
                MomentHeaderPill(
                  label: MomentStrings.post.tr(),
                  enabled: !momentState.addMomentReqState.isLoading,
                  dim: !momentState.isFormValid,
                  onTap: () async {
                            if (!TypedTextCheck.allows(createMomentController.text, field: 'moment')) return;
                            if (createMomentController.text.isNotEmpty ||
                                momentState.multiImages.isNotEmpty) {
                              di<MomentBloc>().add(
                                AddMomentData(
                                  moment: createMomentController.text,
                                  context: context,
                                  data: FormData.fromMap({
                                    "contacts": createMomentController.text,
                                    if (momentState.image != null)
                                      "img": await MultipartFile.fromFile(
                                          momentState.image!.path,
                                          filename: momentState.image!.path
                                              .split('/')
                                              .last),
                                  }),
                                ),
                              );
                            }
                          },
                ),
                AppSpace.md.wBox
              ],
            ),
            body: SingleChildScrollView(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    height: 80,
                    child: _PickMomentImageBody(
                        moment: createMomentController.text),
                  ),
                  AppSpace.lg.hBox,
                  AppTextField.styled(
                    MomentStrings.postMomentHint.tr(),
                    maxLines: 20,
                    minLines: 10,
                    contentPadding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.xl.w),
                    maxLength: 1000,
                    // showMaxLength: true,
                    controller: createMomentController,
                    onChanged: (v) {
                      di<MomentBloc>().add(UpdateValidationEvent(
                          moment: createMomentController.text));
                    },
                    border: InputBorder.none,
                    focusedBorder: InputBorder.none,
                    focusedErrorBorder: InputBorder.none,
                    enabledBorder: InputBorder.none,
                    errorBorder: InputBorder.none,
                    textSize: 16,
                    textColor: ColorManager.textPrimary,
                    fillColor: ColorManager.scaffoldBg,
                    hintStyle: AppText.title(context)
                        .colorExt(ColorManager.secondaryText),
                  ),
                  AppSpace.xl.hBox,
                ],
              ),
            ),
            bottomNavigationBar: Container(
              decoration: BoxDecoration(
                color: ColorManager.surfaceCardColor,
                border: Border(
                  top: BorderSide(
                    color: AppRole.textSecondary.withValues(alpha: (0.5)),
                    width: 0.35,
                  ),
                ),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Padding(
                    padding: EdgeInsets.all(AppSpace.sm.r),
                    child: Row(
                      children: [
                        GestureDetector(
                          onTap: () {
                            di<MomentBloc>().add(const PickMultiPicEvent());
                          },
                          child: Row(
                            children: [
                              Container(
                                decoration: BoxDecoration(
                                  color: ColorManager.primary,
                                  shape: BoxShape.circle,
                                ),
                                padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.sm.h),
                                child: ImageWidget(
                                    height: 16,
                                    width: 18,
                                    boxFit: BoxFit.fill,
                                    image: MomentAssets.addImasges,
                                    color: AppRole.onDark),
                              ),
                              AppSpace.xs.wBox,
                              TextWidget(
                                MomentStrings.addPicture.tr(),
                                style: AppText.body(context)
                                    .colorExt(ColorManager.textPrimary),
                              ),
                            ],
                          ),
                        ),
                        const Spacer(),
                        GestureDetector(
                          onTap: () {
                            di<MomentBloc>().add(ShowEmojiPickerEvent(
                                showEmoji: !momentState.showEmoji));
                          },
                          child: const AppIcon(Icons.emoji_emotions_outlined, tone: AppIconTone.secondary),
                        ),
                      ],
                    ),
                  ),
                  if (momentState.showEmoji) ...[
                    AppSpace.md.hBox,
                    CustomEmojiPicker(
                      textController: createMomentController,
                    ),
                  ],
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
