import 'package:general/src/features/family/family_user_fields.dart';
import 'package:general/src/features/family/family_strings.dart';
import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/typed_text_check.dart';
import 'package:general/src/components/spend_price/price_parse.dart';
import 'package:general/src/features/family/family.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/family/family_routes.dart';

part 'manager_family_event.dart';
part 'manager_family_state.dart';

class ManagerFamilyBloc
    extends Bloc<BaseManagerFamilyEvent, ManagerFamilyStates> {
  final CreateFamilyUC createFamilyUseCase;
  final EditFamilyUC editFamilyUC;

  ManagerFamilyBloc({
    required this.createFamilyUseCase,
    required this.editFamilyUC,
  }) : super(ManagerFamilyStates(
          name: TextEditingController(),
          bio: TextEditingController(),
          formKey: GlobalKey<FormState>(),
        )) {
    on<AssignValueToController>(_initValueToController);
    on<ManagerFamilyEvent>(_handelEventAction);
    on<PickImageEvent>(_onPickImage);
  }

  Future<void> _initValueToController(
    AssignValueToController event,
    Emitter<ManagerFamilyStates> emit,
  ) async {
    emit(state.copyWith(
      name: event.family?.name ?? '',
      bio: event.family?.introduce ?? '',
      pathImage: '',
    ));
  }

  Future<void> _handelEventAction(
    ManagerFamilyEvent event,
    Emitter<ManagerFamilyStates> emit,
  ) async {
    // what is typed goes to the word filter before anything is sent (create and edit alike); a refusal tells the person and sends nothing
    if (!TypedTextCheck.allows(state.name.text, field: 'family_name') || !TypedTextCheck.allows(state.bio.text, field: 'family_bio')) return;
    if (event.familyId == '' || event.familyId == null) {
      if (state.pathImage.isEmpty) {
        AppToast.error(event.context, FamilyStrings.pleaseUploadFamilyImage.tr());
      } else if (state.formKey.currentState?.validate() == false) {
        return;
      } else {
        if (!event.context.mounted) return;
        // The server charges configs.family_price; read it (and the live
        // balance) now so the user sees what this costs before paying.
        final approval = await Places.call('wallet.confirm_spend', {
          'context': event.context,
          'title': FamilyStrings.createFamily.tr(),
          'priceConfigKey': 'family_price',
          // my-data sends `family_price ?? 0`, so its 0 means "no row" (the
          // server then refuses with "Not available now"), never free.
          'fallbackPrice': _positivePrice(MyDataModel.getInstance().familyPrice),
          'itemName': state.name.text,
        });
        if (approval?['approved'] != true) return;
        await _createFamilyEvent(event, (approval?['price'] as int?));
      }
    } else {
      await _editFamily(event.familyId, event.context);
    }
  }

  static int? _positivePrice(String? raw) {
    final price = parsePrice(raw);
    return price != null && price > 0 ? price : null;
  }

  Future<void> _createFamilyEvent(
      ManagerFamilyEvent event, int? confirmedPrice) async {
    emit(state.copyWith(reqState: RequestState.loading));
    final result = await createFamilyUseCase(FamilyParameter(
        bio: state.bio.text,
        name: state.name.text,
        image: File(state.pathImage)));
    result.fold((l) {
      emit(state.copyWith(
          message: NetworkExceptions.getErrorMessage(l),
          reqState: handleErrorResponse(l)));
      Places.call('wallet.spend_failure', {'context': event.context, 'price': confirmedPrice, 'message': state.message});
    }, (r) {
      emit(state.copyWith(
          message: r.message,
          familyId: r.data ?? 0,
          reqState: handleLoadedResponse<int>(r.data)));
      MyDataModel.updateInstance(
          extras: MyDataModel.getInstance().extras.withValue('family_id', state.familyId));
      di<FetchUserDataBloc>()
          .add(UpdateLocalDataEvent(userEntity: MyDataModel.getInstance()));
      di<ShowFamilyBloc>()
          .add(ShowFamilyEvent(familyId: state.familyId.toString()));
      final context = SafeNavigator.context;
      if (context == null) return;
      Navigator.pop(context);
      Navigator.pushNamed(
        context,
        FamilyRoutes.familyScreen,
        arguments: state.familyId.toString(),
      );
    });
  }

  Future<void> _editFamily(String? familyId, BuildContext context) async {
    emit(state.copyWith(reqState: RequestState.loading));
    final result = await editFamilyUC(FamilyParameter(
        bio: state.bio.text,
        name: state.name.text,
        image: state.pathImage.isEmpty ? null : File(state.pathImage),
        id: familyId));
    result.fold((l) {
      emit(state.copyWith(
          message: NetworkExceptions.getErrorMessage(l),
          reqState: handleErrorResponse(l)));
      if (context.mounted) AppToast.error(context, state.message);
    }, (r) {
      emit(state.copyWith(
          message: r.message,
          showFamilyEntity: r.data,
          reqState: handleLoadedResponse<ShowFamilyEntity>(r.data)));

      di<ShowFamilyBloc>().add(EditFamilyLocallyEvent(
        familyParameter: state.showFamilyEntity!,
      ));
      SafeNavigator.context?.popRoute();
    });
  }

  Future<void> _onPickImage(
    PickImageEvent event,
    Emitter<ManagerFamilyStates> emit,
  ) async {
    try {
      final pickedFileResult = await FilePicker.pickFiles(
        type: FileType.custom,
        allowedExtensions: ['jpg', 'png', 'jpeg'],
      );

      if (pickedFileResult != null && pickedFileResult.files.isNotEmpty) {
        if (pickedFileResult.files.first.path!.toLowerCase().endsWith('.gif')) {
          Methods().showWarningGifDialog();
        }
        final filePath = pickedFileResult.files.first.path!;
        final xFile = XFile(filePath);

        final compressedXFile = await Methods().compressFile(xFile: xFile);

        emit(state.copyWith(pathImage: compressedXFile.path));
      }
    } catch (error, stack) {
      logSwallowed(error, stack, 'ManagerFamilyBloc._onPickImage');
      if (event.context.mounted) AppToast.error(event.context, FamilyStrings.pictureNotOpened.tr());
    }
  }
}
