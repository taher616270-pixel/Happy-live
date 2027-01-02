/// Lets fire-and-forget cache-space Hive initialization finish before a
/// test closes Hive and deletes its temporary directory.
Future<void> settleCacheSpaces() =>
    Future<void>.delayed(const Duration(milliseconds: 100));
