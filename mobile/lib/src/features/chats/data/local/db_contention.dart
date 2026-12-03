// ignore: experimental_member_use
import 'package:drift/remote.dart';
import 'package:sqlite3/common.dart';

typedef RecoverableDbErrorReporter = void Function(
    Object error, StackTrace stack, String context);

bool isDbLockedError(Object error) {
  Object e = error;
  if (e is DriftRemoteException) e = e.remoteCause;
  if (e is SqliteException) {
    final code = e.resultCode & 0xff;
    return code == 5 || code == 6;
  }
  final text = e.toString();
  return text.contains('database is locked') ||
      text.contains('database table is locked');
}
