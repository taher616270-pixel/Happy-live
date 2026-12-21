import 'package:general/src/core/base/slots.dart';

/// Whether the ranking screen can be opened now: the ranking feature is installed and the server has not closed it.
/// Entries to the ranking are drawn only when this is true.
bool get rankingEntryVisible =>
    homeActions.visible().any((a) => a.id == 'ranking');
