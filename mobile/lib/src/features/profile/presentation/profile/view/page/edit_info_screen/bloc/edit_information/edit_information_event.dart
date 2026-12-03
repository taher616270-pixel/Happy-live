part of 'edit_information_bloc.dart';

sealed class BaseEditInformationEvent extends Equatable {
  const BaseEditInformationEvent();

  @override
  List<Object?> get props => [];
}

final class InitialStateEvent extends BaseEditInformationEvent {
  const InitialStateEvent();
}

final class PickImageEvent extends BaseEditInformationEvent {
  final bool fromCamera;

  const PickImageEvent({required this.fromCamera});
  @override
  List<Object?> get props => [fromCamera];
}

final class PickCoverImageEvent extends BaseEditInformationEvent {
  final bool fromCamera;
  final bool isReplace;
  final int? previousImageId;

  /// Several photos from the album in one pick (an empty tile); a replace and the camera always take one.
  final bool multiple;

  const PickCoverImageEvent({
    required this.fromCamera,
    required this.isReplace,
    this.previousImageId,
    this.multiple = false,
  });
  @override
  List<Object?> get props => [fromCamera, isReplace, previousImageId, multiple];
}

final class DeleteCoverImageEvent extends BaseEditInformationEvent {
  /// The id of the photo on the server: a photo is removed by its id, never by its place in a list or by its path.
  final int imageId;
  const DeleteCoverImageEvent({required this.imageId});
  @override
  List<Object?> get props => [imageId];
}

class CropImageEvent extends BaseEditInformationEvent {
  final XFile image;
  final bool isCover;
  final bool? isGif;
  final bool isReplace;
  final int? previousImageId;

  const CropImageEvent(
    this.image,
    this.isCover,
    this.isReplace,
    this.previousImageId,
    this.isGif,
  );
  @override
  List<Object?> get props => [
    image,
    isCover,
    isReplace,
    previousImageId,
    isGif,
  ];
}

final class EditInformationEvent extends BaseEditInformationEvent {
  final String? bio;
  final String? name;

  /// Fields a feature adds to the profile update (the birthday), sent as they are.
  final Map<String, String> extraFields;
  final File? image;
  final int? countryId;
  final String? age;
  final String? email;

  const EditInformationEvent({
    this.bio,
    this.name,
    this.extraFields = const {},
    this.image,
    this.countryId,
    this.age,
    this.email,
  });
}

final class AssignInformationEvent extends BaseEditInformationEvent {}

final class ActiveSaveButtonEvent extends BaseEditInformationEvent {
  final bool isUserName;
  const ActiveSaveButtonEvent({required this.isUserName});
  @override
  List<Object?> get props => [isUserName];
}
