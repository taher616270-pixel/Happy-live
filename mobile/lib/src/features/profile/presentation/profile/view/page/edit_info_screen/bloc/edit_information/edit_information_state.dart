part of 'edit_information_bloc.dart';

class EditInformationState extends Equatable {
  final TextEditingController name, bio;
  final File? image;

  /// Cover photos picked and not yet answered by the server.
  final List<File> newCovers;
  final RequestState requestState;
  final String message;
  final bool isSaveButtonActive;

  final GlobalKey<FormState> formKey;

  const EditInformationState({
    required this.formKey,
    required this.name,
    required this.bio,
    this.image,
    this.newCovers = const [],
    this.requestState = RequestState.idle,
    this.message = '',
    this.isSaveButtonActive = false,
  });

  EditInformationState copyWith({
    String? name,
    String? bio,
    RequestState? requestState,
    File? image,
    List<File>? newCovers,
    String? message,
    bool isImageNull = false,
    bool isCoverImageNull = false,
    GlobalKey<FormState>? formKey,
    bool? isSaveButtonActive,
  }) {
    return EditInformationState(
      name: this.name..text = name ?? this.name.text,
      bio: this.bio..text = bio ?? this.bio.text,
      requestState: requestState ?? this.requestState,
      message: message ?? this.message,
      image: isImageNull ? null : image ?? this.image,
      newCovers: isCoverImageNull ? const [] : newCovers ?? this.newCovers,
      formKey: formKey ?? this.formKey,
      isSaveButtonActive: isSaveButtonActive ?? this.isSaveButtonActive,
    );
  }

  @override
  List<Object?> get props => [
    formKey,
    name,
    image,
    newCovers,
    requestState,
    message,
    bio,
    isSaveButtonActive,
  ];
}
