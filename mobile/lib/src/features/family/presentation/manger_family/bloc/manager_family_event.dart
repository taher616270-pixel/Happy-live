part of 'manager_family_bloc.dart';

sealed class BaseManagerFamilyEvent extends Equatable {
  final String? familyId;
  const BaseManagerFamilyEvent({this.familyId});
  @override
  List<Object?> get props => [
        familyId
      ];
}

class ManagerFamilyEvent extends BaseManagerFamilyEvent {
  final BuildContext context;
  const ManagerFamilyEvent({
    required super.familyId,
    required this.context,
  });
}

/// Picks the family picture. A cancelled or failed pick keeps the picture already chosen.
class PickImageEvent extends BaseManagerFamilyEvent {
  final BuildContext context;
  const PickImageEvent({required this.context});
}

class EditFamilyEvent extends BaseManagerFamilyEvent {
  const EditFamilyEvent();
}

/// The form opens: filled from [family] when it edits one, empty (and without a picked picture) when it creates one.
class AssignValueToController extends BaseManagerFamilyEvent {
  final ShowFamilyEntity? family;

  const AssignValueToController({this.family});
}
