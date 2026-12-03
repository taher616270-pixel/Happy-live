part of 'add_information_bloc.dart';

class AddInformationState extends Equatable {
  /// What the gender field holds: a value the app owns, never the translated label.
  static const String male = '1';
  static const String female = '0';

  final TextEditingController name, gender, email;
  final File? image;
  final RequestState requestState;
  final String message;
  final GlobalKey<FormState> formKey;
  final SignInPrefill? kThirdPartyEntity;

  /// What the features that fill the `add_info.fields` place put in the form, by field name.
  final Map<String, String> extraFields;

  /// What the server refused in the last save, by field name (its text, already in the user's language).
  final Map<String, List<String>> fieldErrors;

  const AddInformationState({
    required this.formKey,
    required this.name,
    required this.email,
    required this.gender,
    this.image,
    this.requestState = RequestState.idle,
    this.message = '',
    this.kThirdPartyEntity ,
    this.extraFields = const {},
    this.fieldErrors = const {},
  });

  AddInformationState copyWith({
    String? name,
    String? gender,
    String? email,
    RequestState? requestState,
    File? image,
    String? message,
    GlobalKey<FormState>? formKey,
    SignInPrefill? kThirdPartyEntity,
    Map<String, String>? extraFields,
    Map<String, List<String>>? fieldErrors,
  }) {
    return AddInformationState(
      name: this.name.copyWith(text: name),
      gender: this.gender.copyWith(text: gender),
      email: this.email.copyWith(text: email),
      requestState: requestState ?? this.requestState,
      message: message ?? this.message,
      image: image ?? this.image,
      formKey: formKey ?? this.formKey,
      kThirdPartyEntity: kThirdPartyEntity ?? this.kThirdPartyEntity,
      extraFields: extraFields ?? this.extraFields,
      fieldErrors: fieldErrors ?? this.fieldErrors,

    );
  }

  @override
  List<Object?> get props => [
        formKey,
        name,
        gender,
        email,
        image,
        requestState,
        message,
    kThirdPartyEntity,
        extraFields,
        fieldErrors,
      ];
}
