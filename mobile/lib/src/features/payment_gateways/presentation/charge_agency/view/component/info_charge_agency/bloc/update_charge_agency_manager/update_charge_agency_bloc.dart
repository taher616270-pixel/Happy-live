import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';
import 'package:mime/mime.dart';
import 'package:path/path.dart' as p;
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';

part 'update_charge_agency_event.dart';

part 'update_charge_agency_state.dart';

class UpdateChargeAgencyBloc
    extends Bloc<BaseUpdateChargeAgencyEvent, UpdateChargeAgencyState> {
  final UpdateAgencyInfoUC updateChargeAgencyUC;
  final ImagePicker _imagePicker = ImagePicker();

  UpdateChargeAgencyBloc({required this.updateChargeAgencyUC})
      : super(UpdateChargeAgencyState(
            textEditingController: TextEditingController())) {
    on<UpdateChargeAgencyEvent>(
      (event, emit) async {
        if (event.isFirstLoading == true) {
          emit(state.copyWith(pathImg: state.pathImg));
        }
        AppToast.success(event.context!, StringManager.loading.tr());
        final result = await updateChargeAgencyUC(UpdateChargeAgencyParam(
          appOwnerId: MyDataModel.getInstance().id!,
          phone: MyDataModel.getInstance().phone!,
          agencyId: event.agencyId,
          image: state.imageFile,
          name: state.textEditingController.text,
        ));

        result.fold(
            (failure) {
          emit(
            state.copyWith(
              message: NetworkExceptions.getErrorMessage(failure),

              state: RequestState.error, // Using NetworkExceptions
            ),
          );

          AppToast.error(event.context, state.message);
        },
            // Success case
            (success) {
          emit(
            state.copyWith(
                message: success.message,
                pathImg: state.pathImg,
                state: RequestState.loaded),
          );

          di<GetChargeAgencyBloc>()
              .add(EditChargeAgencyLocallyEvent(entity: success.data));
          AppToast.success(event.context, state.message);
        });
      },
    );

    on<PickImageEvent>(_onPickImage);
    on<UnPickImageEvent>(_unPickImageEvent);

    on<SetNameEvent>(_setName);
    // on<ControllerDisposeEvent>(_controllerDispose);
  }



  Future<void> _onPickImage(
      PickImageEvent event,
      Emitter<UpdateChargeAgencyState> emit,
      ) async {
    try {
      final pickedFile =
          await Methods.pickImageSafely(_imagePicker, source: event.source);

      if (pickedFile == null) {
        emit(state.copyWith(message: StringManager.noImageSelected.tr()));
        return;
      }

      final filePath = pickedFile.path;
      final file = File(filePath);

      // ✅ Extension whitelist
      final allowedExtensions = ['.jpg', '.jpeg', '.png'];
      final ext = p.extension(filePath).toLowerCase();

      if (!allowedExtensions.contains(ext)) {
        Methods().showWarningGifDialog(); // Reuse for all invalid formats
        return;
      }

      // ✅ MIME type check (for safety)
      final mimeType = lookupMimeType(filePath) ?? '';
      if (!mimeType.startsWith('image/')) {
        Methods().showWarningGifDialog();
        return;
      }

      // ✅ All good
      emit(
        state.copyWith(
          pathImg: file.path,
          imageFile: file,
          phone: event.phone,
          id: event.id,
        ),
      );
    } catch (error) {
      emit(state.copyWith(message: '$error'));
    }
  }


  Future<void> _unPickImageEvent(
    UnPickImageEvent event,
    Emitter<UpdateChargeAgencyState> emit,
  ) async {
    emit(
      state.copyWith(
        pathImg: '',
      ),
    );
  }

  void _setName(
    SetNameEvent event,
    Emitter<UpdateChargeAgencyState> emit,
  ) {
    emit(state.copyWith(controllerText: event.name));
  }

//   @override
//   Future<void> close() {
// state.textEditingController.dispose();    return super.close();
//   }
// void _controllerDispose(
//     ControllerDisposeEvent event,
//   Emitter<UpdateChargeAgencyState> emit,
// ) {
//
//
//
//
// }
}
