import 'package:general/src/features/profile/profile_reads.dart';
import 'package:general/src/features/profile/profile_user_fields.dart';
import 'dart:async';
import 'dart:io';
import 'package:image_cropper/image_cropper.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/domain/entities/profile_params.dart';
import 'package:general/src/features/profile/domain/profile_use_case/add_info_uc.dart';
import 'package:general/src/features/profile/domain/profile_use_case/replace_cover_image_uc.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

part 'edit_information_event.dart';
part 'edit_information_state.dart';

class EditInformationBloc
    extends Bloc<BaseEditInformationEvent, EditInformationState> {
  final ProfileAddInfoUc addInfoUc;
  final ReplaceCoverImageUseCase replaceCoverImageUseCase;

  /// The cover tiles of the edit screen.
  static const int coverSlots = 6;

  bool isPicking = false;

  EditInformationBloc({
    required this.addInfoUc,
    required this.replaceCoverImageUseCase,
  }) : super(
         EditInformationState(
           formKey: GlobalKey<FormState>(),
           name: TextEditingController(),
           bio: TextEditingController(),
         ),
       ) {
    on<PickImageEvent>(_pickFileEvent);
    on<EditInformationEvent>(_addInformation);
    on<AssignInformationEvent>(_assignInfo);
    on<InitialStateEvent>(_initialStateEEvent);
    on<ActiveSaveButtonEvent>(_activeSaveButtonEvent);
    on<CropImageEvent>(_cropImageEvent);
    on<PickCoverImageEvent>(_pickCoverFileEvent);
    on<DeleteCoverImageEvent>(_deleteCoverFileEvent);
  }
  void _assignInfo(
    AssignInformationEvent event,
    Emitter<EditInformationState> emit,
  ) {
    emit(
      state.copyWith(
        name: MyDataModel.getInstance().name,
        bio: MyDataModel.getInstance().bio,
        isSaveButtonActive: false,
        requestState: RequestState.idle,
      ),
    );
  }

  void _initialStateEEvent(
    InitialStateEvent event,
    Emitter<EditInformationState> emit,
  ) => emit(state.copyWith(requestState: RequestState.idle));

  void _activeSaveButtonEvent(
    ActiveSaveButtonEvent event,
    Emitter<EditInformationState> emit,
  ) {
    if (event.isUserName) {
      bool isValid = (state.name.text.isNotEmpty);
      if (state.isSaveButtonActive != isValid) {
        emit(state.copyWith(isSaveButtonActive: isValid));
      }
    } else {
      bool isValid = (state.bio.text.isNotEmpty);
      if (state.isSaveButtonActive != isValid) {
        emit(state.copyWith(isSaveButtonActive: isValid));
      }
    }
  }

  Future<void> _pickFileEvent(
    PickImageEvent event,
    Emitter<EditInformationState> emit,
  ) async {
    if (isPicking) return;
    isPicking = true;
    try {
      final ImagePicker picker = ImagePicker();
      XFile? result = await Methods.pickImageSafely(
        picker,
        source: event.fromCamera ? ImageSource.camera : ImageSource.gallery,
      );

      if (result != null) {
        // A GIF is refused here for a user without the animated-avatar privilege (the server refuses it too; this gives the message before the upload).
        if (result.path.toLowerCase().endsWith('.gif') &&
            !profileUserCan(
              MyDataModel.getInstance().extras,
              animatedImageUploadCapability,
            )) {
          Methods().showWarningGifDialog();
          emit(state.copyWith(isImageNull: true));
          return;
        } else {
          // The extension is compared without regard to case, like the guard above.
          if (result.path.toLowerCase().endsWith('.gif')) {
            add(CropImageEvent(result, false, false, null, true));
          } else {
            final pick = await Methods().compressFile(xFile: result);
            add(CropImageEvent(pick, false, false, null, null));
          }
        }
      } else {
        emit(state.copyWith(isImageNull: true));
      }
    } on PlatformException catch (_) {
      emit(state.copyWith(isImageNull: true, requestState: RequestState.idle));
    } catch (error) {
      emit(
        state.copyWith(
          isImageNull: true,
          requestState: RequestState.error,
          message: StringManager.somethingWrong.tr(),
        ),
      );
    } finally {
      isPicking = false;
    }
  }

  Future<void> _cropImageEvent(
    CropImageEvent event,
    Emitter<EditInformationState> emit,
  ) async {
    add(AssignInformationEvent());

    try {
      if (event.isGif != true) {
        final CroppedFile? croppedFile = await ImageCropper().cropImage(
          sourcePath: event.image.path,
          maxWidth: 2048,
          maxHeight: 2048,
          compressFormat: ImageCompressFormat.jpg,
          uiSettings: [
            AndroidUiSettings(
              toolbarTitle: StringManager.photo.tr(),
              toolbarColor: AppRole.bar,
              toolbarWidgetColor: AppRole.onBar,
              initAspectRatio: CropAspectRatioPreset.square,
              lockAspectRatio: false,
              hideBottomControls: true,
              cropFrameStrokeWidth: 2,
              cropGridStrokeWidth: 2,
              showCropGrid: true,
              aspectRatioPresets: [
                CropAspectRatioPreset.original,
                CropAspectRatioPreset.square,
                CropAspectRatioPreset.ratio4x3,
                CropAspectRatioPresetCustom(),
              ],
            ),
            IOSUiSettings(
              title: StringManager.photo.tr(),
              aspectRatioLockEnabled: false,
              hidesNavigationBar: false,
              rotateButtonsHidden: true,
              rotateClockwiseButtonHidden: true,
              resetButtonHidden: true,
            ),
          ],
        );
        if (croppedFile != null) {
          File finalFile = File(croppedFile.path);
          if (event.isReplace) {
            final result = await replaceCoverImageUseCase(
              ReplaceCoverImageParametersUC(
                newImage: finalFile,
                previousImageId: event.previousImageId,
              ),
            );
            result.fold(
              (left) {
                emit(
                  state.copyWith(
                    requestState: RequestState.error,
                    message: NetworkExceptions.getErrorMessage(left),
                  ),
                );
              },
              (right) {
                emit(
                  state.copyWith(
                    requestState: RequestState.loaded,
                    message: right.message,
                  ),
                );
                _refreshMyData();
              },
            );
          } else {
            if (event.isCover) {
              emit(state.copyWith(newCovers: [finalFile]));
            } else {
              emit(state.copyWith(image: finalFile));
            }
            add(const EditInformationEvent());
          }
        }
      } else {
        File finalFile = File(event.image.path);
        if (event.isReplace) {
          final result = await replaceCoverImageUseCase(
            ReplaceCoverImageParametersUC(
              newImage: finalFile,
              previousImageId: event.previousImageId,
            ),
          );
          result.fold(
            (left) {
              emit(
                state.copyWith(
                  requestState: RequestState.error,
                  message: NetworkExceptions.getErrorMessage(left),
                ),
              );
            },
            (right) {
              emit(
                state.copyWith(
                  requestState: RequestState.loaded,
                  message: right.message,
                ),
              );
              _refreshMyData();
            },
          );
        } else {
          if (event.isCover) {
            emit(state.copyWith(newCovers: [finalFile]));
          } else {
            emit(state.copyWith(image: finalFile));
          }
          add(const EditInformationEvent());
        }
      }
    } catch (error) {
      if (event.isCover) {
        emit(
          state.copyWith(
            isCoverImageNull: true,
            requestState: RequestState.error,
            message: StringManager.somethingWrong.tr(),
          ),
        );
      } else {
        emit(
          state.copyWith(
            isImageNull: true,
            requestState: RequestState.error,
            message: StringManager.somethingWrong.tr(),
          ),
        );
      }
    }
  }

  Future<void> _pickCoverFileEvent(
    PickCoverImageEvent event,
    Emitter<EditInformationState> emit,
  ) async {
    if (isPicking) return;
    isPicking = true;
    try {
      final ImagePicker picker = ImagePicker();
      final free =
          coverSlots - (MyDataModel.getInstance().multiImages?.length ?? 0);
      // image_picker takes a multi pick only for two photos or more: the last free slot is a single pick
      if (event.multiple &&
          !event.fromCamera &&
          !event.isReplace &&
          free >= 2) {
        final picked = await picker.pickMultiImage(limit: free);
        final files = <File>[];
        var sawGif = false;
        for (final x in picked) {
          if (x.path.toLowerCase().endsWith('.gif')) {
            sawGif = true;
            continue;
          }
          files.add(File((await Methods().compressFile(xFile: x)).path));
        }
        if (sawGif) Methods().showWarningGifDialog();
        if (files.isEmpty) {
          emit(state.copyWith(isCoverImageNull: true));
        } else {
          emit(state.copyWith(newCovers: files));
          add(const EditInformationEvent());
        }
        return;
      }
      XFile? result = await Methods.pickImageSafely(
        picker,
        source: event.fromCamera ? ImageSource.camera : ImageSource.gallery,
      );

      if (result != null) {
        if (result.path.toLowerCase().endsWith('.gif')) {
          Methods().showWarningGifDialog();
          emit(state.copyWith(isCoverImageNull: true));
        } else {
          final pick = await Methods().compressFile(xFile: result);
          add(
            CropImageEvent(
              pick,
              true,
              event.isReplace,
              event.previousImageId,
              false,
            ),
          );
        }
      } else {
        emit(state.copyWith(isCoverImageNull: true));
      }
    } catch (error) {
      emit(
        state.copyWith(
          isCoverImageNull: true,
          requestState: RequestState.error,
          message: StringManager.somethingWrong.tr(),
        ),
      );
    } finally {
      isPicking = false;
    }
  }

  /// One photo, by its id: the save names nothing else, so nothing else is removed.
  void _deleteCoverFileEvent(
    DeleteCoverImageEvent event,
    Emitter<EditInformationState> emit,
  ) {
    _assignInfo(AssignInformationEvent(), emit);
    add(
      EditInformationEvent(
        extraFields: {'delete_multi_image[0]': '${event.imageId}'},
      ),
    );
  }

  Future<void> _addInformation(
    EditInformationEvent event,
    Emitter<EditInformationState> emit,
  ) async {
    emit(state.copyWith(requestState: RequestState.loading));

    final result = await addInfoUc(
      ProfileInfoParams(
        name: state.name.text,
        bio: state.bio.text,
        image: state.image,
        extraFields: event.extraFields,
        extraFiles: [
          for (var i = 0; i < state.newCovers.length; i++)
            MapEntry('new_multi_image[$i]', state.newCovers[i]),
        ],
      ),
    );

    result.fold(
      (left) {
        emit(
          state.copyWith(
            isCoverImageNull: true,
            // The photo that was just answered (saved or refused) must not ride along with the next save of a name or a bio.
            isImageNull: true,
            requestState: RequestState.error,
            message: NetworkExceptions.getErrorMessage(left),
            isSaveButtonActive: false,
          ),
        );
      },
      (right) {
        emit(
          state.copyWith(
            requestState: RequestState.loaded,
            message: right.message,
            isCoverImageNull: true,
            isImageNull: true,
          ),
        );
        _refreshMyData();
      },
    );
  }

  /// A photo added, removed or replaced, a name or a bio saved: the answer already carries the gallery as the server holds it (the held user was
  /// updated from it), so tell the screens now, then re-fetch my-data so the screens bound to FetchUserDataBloc (the "me" tab header, the cover
  /// tiles) show it without a manual pull-to-refresh. A replace answers with a message only, so it needs the re-fetch to show the new picture.
  void _refreshMyData() {
    di<FetchUserDataBloc>().add(
      UpdateLocalDataEvent(userEntity: MyDataModel.getInstance()),
    );
    di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
  }

  @override
  Future<void> close() {
    state.name.dispose();
    state.bio.dispose();
    return super.close();
  }
}

class CropAspectRatioPresetCustom implements CropAspectRatioPresetData {
  @override
  (int, int)? get data => (2, 3);

  @override
  String get name => '2x3';
}
