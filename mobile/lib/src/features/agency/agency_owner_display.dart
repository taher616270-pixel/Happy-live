import 'package:easy_localization/easy_localization.dart';
import 'package:general/src/features/agency/agency_strings.dart';

/// An agency is permanent, but its owner seat can be empty — the owner
/// withdrew and an admin has not appointed a replacement yet.
///
/// The API still returns a fully-formed owner object in that state, with
/// `id: 0` and empty strings, so **the id is what says the seat is vacant**,
/// never the name. Reading the name alone renders a blank where a person
/// should be, and any tap built on the id navigates to a user that does not
/// exist. Every screen that shows an agency owner goes through here so they
/// all say the same thing.
bool agencyOwnerSeatIsVacant(int? ownerId) => (ownerId ?? 0) <= 0;

String agencyOwnerDisplayName(int? ownerId, String? ownerName) =>
    agencyOwnerSeatIsVacant(ownerId)
        ? AgencyStrings.agencyHasNoOwner.tr()
        : (ownerName ?? '');
