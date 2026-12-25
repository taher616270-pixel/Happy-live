import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/first_info/sign_in_prefill.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/profile/domain/entities/profile_params.dart';
import 'package:general/src/features/profile/domain/profile_use_case/add_info_uc.dart';

part 'add_information_event.dart';

part 'add_information_state.dart';

class AddInformationBloc
    extends Bloc<BaseAddInformationEvent, AddInformationState> {
  final ProfileAddInfoUc addInfoUc;

  AddInformationBloc({required this.addInfoUc})
      : super(
          AddInformationState(
            formKey: GlobalKey<FormState>(),
            name: TextEditingController(),
            gender: TextEditingController(),
            email: TextEditingController(),
          ),
        ) {
    on<UsernameEvent>(_usernameEvent);
    on<SelectedGenderEvent>(_genderEvent);
    on<ExtraFieldEvent>(_extraFieldEvent);
    on<AddInformationEvent>(_addInformation);
    on<UserImageEvent>(_userImageEvent);
    on<ThirdPartyEvent>(_kThirdPartyEvent);
  }


  void _kThirdPartyEvent(
      ThirdPartyEvent event, Emitter<AddInformationState> emit) {
    emit(
      state.copyWith(kThirdPartyEntity: event.kThirdPartyEntity),
    );
  }

  void _usernameEvent(
    UsernameEvent event,
    Emitter<AddInformationState> emit,
  ) =>
      emit(state.copyWith(name: event.name));

  void _userImageEvent(
    UserImageEvent event,
    Emitter<AddInformationState> emit,
  ) =>
      emit(state.copyWith(image: event.image));

  void _genderEvent(
    SelectedGenderEvent event,
    Emitter<AddInformationState> emit,
  ) =>
      emit(state.copyWith(gender: event.gender));

  void _extraFieldEvent(
    ExtraFieldEvent event,
    Emitter<AddInformationState> emit,
  ) {
    final fields = Map<String, String>.of(state.extraFields);
    final value = event.fieldValue;
    if (value == null || value.isEmpty) {
      fields.remove(event.key);
    } else {
      fields[event.key] = value;
    }
    emit(state.copyWith(extraFields: fields));
  }

  Future<void> _addInformation(
    AddInformationEvent event,
    Emitter<AddInformationState> emit,
  ) async {
    if (state.formKey.currentState?.validate() == false) {
      return;
    }
    emit(
      state.copyWith(requestState: RequestState.loading, fieldErrors: const {}),
    );

    final result = await addInfoUc(
      ProfileInfoParams(
        name: state.name.text,
        image: state.image,
        email: state.email.text,
        gender: state.gender.text.isEmpty ? null : (state.gender.text == AddInformationState.male ? 1 : 0),
        extraFields: state.extraFields,
      ),
    );

    result.fold(
      (left) {
        emit(
          state.copyWith(
            requestState: RequestState.error,
            message: NetworkExceptions.getErrorMessage(left),
            fieldErrors: left.fields,
          ),
        );
        // The refusal the server named for a field is the readable reason;
        // the generic message can be empty, which showed a red toast with
        // nothing to read.
        final fieldMessage = left.fields.values
            .expand((messages) => messages)
            .where((message) => message.trim().isNotEmpty)
            .firstOrNull;
        AppToast.error(
          event.context,
          fieldMessage ??
              (state.message.trim().isNotEmpty
                  ? state.message
                  : NetworkExceptions.getErrorMessage(left)),
        );
      },
      (right) {
        Methods.identifyUserForCrashlytics();
        emit(
          state.copyWith(
              requestState: RequestState.loaded, message: right.message),
        );
        if (event.isNavLayout == true && event.context.mounted) {
          AppToast.success(event.context, state.message);
          // The answer carries what the server holds: the first-entry gate lets the person in when nothing is missing, and keeps the form up when something still is.
          di<FetchUserDataBloc>().add(UpdateLocalDataEvent(userEntity: MyDataModel.getInstance()));
          di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
        }
      },
    );
  }

  @override
  Future<void> close() {
    state.name.dispose();
    state.gender.dispose();
    state.email.dispose();
    return super.close();
  }
}
