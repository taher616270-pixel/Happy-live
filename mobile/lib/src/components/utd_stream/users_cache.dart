import 'package:general/src/components/utd_stream/room_hive.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/core/index.dart';

/// The profiles of the people seen in a room (audio or live), kept on the device.
class UsersCache {
  static final UsersCache _instance = UsersCache._internal();

  factory UsersCache() => _instance;
  UsersCache._internal();

  /// كان ناقص: الكاش ده كان دائم — بلا مدة صلاحية وبلا إعادة تحقق. والمخزَّن
  /// جوّاه بيانات مشتراة بتنتهي (شارة VIP، لون الاسم، إطار البروفايل)، و
  /// getUsersByIds بترجّع النسخة المكاشة فورًا وما بتروحش للسيرفر طول ما هي
  /// موجودة. النتيجة كانت إن اشتراك VIP يخلص وكل مَن فتح البروفايل ده قبل كده
  /// يفضل شايف الشارة للأبد (الكاش على الديسك، فقفل التطبيق ما بيصلّحش).
  ///
  /// ٦ ساعات: أقصر وحدة بيع للامتيازات هي اليوم (شاشة الشراء بتعرض
  /// «/expire يوم»)، فالشارة لازم تختفي في نفس اليوم — و٦ ساعات بتضمن ده
  /// بهامش ٤×. وفي نفس الوقت أقصر من كاش الـbootstrap (١٢ ساعة) فبيانات عرض
  /// المستخدمين ما تبقاش أقدم من بيانات التطبيق نفسه. رد /users/details مافيهوش
  /// أي إشارة نضارة (لا ETag ولا updated_at ولا expire) نبني عليها بدل الرقم.
  static const Duration _ttl = Duration(hours: 6);

  /// مفتاح ختم الوقت. محلي للكاش ومابيخرجش في أي payload: toMap/fromMap
  /// بتوع UserInRoomModel مستخدمين هنا بس، والمفتاح ده بيتضاف على نسخة من
  /// الماب وبيتشال قبل ما الموديل يتبني.
  static const String _cachedAtKey = '_cached_at';

  UserInRoomModel? getUser(int id) {
    final rawMap = HiveManager.instance.getData<Map>(
      RoomHive.usersBox,
      id.toString(),
    );

    if (rawMap == null) return null;

    final map = Map<String, dynamic>.from(rawMap);

    // مدخلة منتهية (أو قديمة من قبل ما الختم يتضاف) = كأنها مش موجودة، فالمسار
    // الحالي في getUsersByIds بيروح للسيرفر لوحده ويعيد الكتابة بختم جديد.
    final cachedAt = map[_cachedAtKey];
    if (cachedAt is! int ||
        DateTime.now().millisecondsSinceEpoch - cachedAt >= _ttl.inMilliseconds) {
      return null;
    }
    map.remove(_cachedAtKey);

    return UserInRoomModel.fromMap(map);
  }

  Future<void> setUser(UserInRoomModel user) async {
    // Never cache a user with an invalid id (0/null). A failed lookup defaults to
    // id 0, and caching under key "0" poisons it — later id-0 reads then return
    // this stale user as someone else's profile.
    if (user.id == null || user.id! <= 0) return;
    final key = user.id.toString();
    final box = await HiveManager.instance.openBox(
      RoomHive.usersBox,
    );

    if (box.containsKey(key)) {
      await box.delete(key); // explicitly remove old data
    }

    await HiveManager.instance.saveData<Map<String, dynamic>>(
      RoomHive.usersBox,
      key,
      {
        ...user.toMap(),
        _cachedAtKey: DateTime.now().millisecondsSinceEpoch,
      },
    );
  }

  Future<void> removeUser(int id) async {
    await HiveManager.instance.deleteData(
      RoomHive.usersBox,
      id.toString(),
    );
  }
}
