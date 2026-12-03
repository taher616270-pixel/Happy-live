import 'package:general/src/core/index.dart';

class HiveManager {
  static final HiveManager instance = HiveManager._internal();

  factory HiveManager() => instance;

  HiveManager._internal();

  /// Open a Hive box if not already open
  Future<Box> openBox(String boxName) async {
    if (!Hive.isBoxOpen(boxName)) {
      return await Hive.openBox(boxName);
    }
    return Hive.box(boxName);
  }

  /// Save data into Hive box
  Future<void> saveData<T>(String boxName, String key, T value) async {
    try {
      Box box = await openBox(boxName);
      await box.put(key, value);
    } catch (e) {
      Methods.printLog("Error saving data in $boxName: $e");
    }
  }

  /// Get data from Hive box
  T? getData<T>(String boxName, String key, {T? defaultValue}) {
    try {
      if (Hive.isBoxOpen(boxName)) {
        final box = Hive.box(boxName);
        return box.get(key, defaultValue: defaultValue);
      } else {
        Methods.printLog("Box $boxName is not open.");
      }
    } catch (e) {
      Methods.printLog("Error retrieving data from $boxName: $e");
    }
    return defaultValue;
  }

  /// Delete data from Hive box
  Future<void> deleteData(String boxName, String key) async {
    try {
      Box box = await openBox(boxName);
      await box.delete(key);
      Methods.printLog("Data deleted in $boxName with key $key");
    } catch (e) {
      Methods.printLog("Error deleting data in $boxName: $e");
    }
  }

  /// Wipe every entry in a box, keeping the box itself open.
  ///
  /// Used by the logout teardown: some boxes hold OTHER users' cached
  /// display data. Those must not
  /// survive a sign-out onto the next account on the same device.
  Future<void> clearBox(String boxName) async {
    try {
      final box = await openBox(boxName);
      await box.clear();
    } catch (e) {
      Methods.printLog("Error clearing box $boxName: $e");
    }
  }
}
