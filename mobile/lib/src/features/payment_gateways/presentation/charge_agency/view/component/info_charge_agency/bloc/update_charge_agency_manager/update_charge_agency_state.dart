part of 'update_charge_agency_bloc.dart';

class UpdateChargeAgencyState extends Equatable {
  final String message;
  final String phone;
  final String id;
  final String pathImg;
  final RequestState state;
final TextEditingController textEditingController;
final File? imageFile;
  const UpdateChargeAgencyState({
    this.message = '',
    this.phone = '',
    this.id = '',
    this.pathImg = '',
    this.imageFile ,
    this.state = RequestState.idle,
    required  this.textEditingController ,

  });

  @override
  List<Object?> get props =>
      [message, phone, id, pathImg, state];

  // Adding the copyWith method
  UpdateChargeAgencyState copyWith({
    String? message,
    String? phone,
    String? id,
    String? pathImg,
    RequestState? state,
    String? controllerText,
    File? imageFile
  }) {
    return UpdateChargeAgencyState(
      message: message ?? this.message,
      phone: phone ?? this.phone,
      id: id ?? this.id,
      pathImg: pathImg ?? this.pathImg,
      state: state ?? this.state,
      textEditingController: textEditingController.copyWith(text: controllerText) ,
      imageFile: imageFile ?? this.imageFile,
    );
  }
}
