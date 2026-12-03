part of 'add_information_bloc.dart';

sealed class BaseAddInformationEvent extends Equatable {
  final DateTime? dateTime;
  final String? gender;
  final File? image;
  final String? name;
  final SignInPrefill? kThirdPartyEntity;

  const BaseAddInformationEvent({
    this.gender,
    this.dateTime,
    this.image,
    this.name,
    this.kThirdPartyEntity,
  });

  @override
  List<Object?> get props => [gender, dateTime, image, name];
}

class ThirdPartyEvent extends BaseAddInformationEvent {
  const ThirdPartyEvent({super.kThirdPartyEntity});
}

final class SelectedGenderEvent extends BaseAddInformationEvent {
  const SelectedGenderEvent({required super.gender});
}

/// A feature's field of the form changed ([value] null clears it).
final class ExtraFieldEvent extends BaseAddInformationEvent {
  final String key;
  final String? fieldValue;

  const ExtraFieldEvent({required this.key, required this.fieldValue});

  @override
  List<Object?> get props => [key, fieldValue];
}

final class AddInformationEvent extends BaseAddInformationEvent {
  final BuildContext context;
  final bool isNavLayout;

  const AddInformationEvent({
    required this.context,
    this.isNavLayout = true,
  });

  @override
  List<Object?> get props => [context, isNavLayout];
}

final class UsernameEvent extends BaseAddInformationEvent {
  const UsernameEvent({required super.name});
}

final class UserImageEvent extends BaseAddInformationEvent {
  const UserImageEvent({required super.image});
}
