// صفحة تعديل الملف الشخصي — منقولة كما هي من TGParty
// (mobile/lib/src/features/profile/presentation/profile/view/page/
// edit_info_screen/ + personal_data/): صورة دائرية بزر كاميرا، بلاطة
// «تغيير الغلاف»، ثم بطاقة صفوف: الاسم، تاريخ الميلاد، البلد (علم)،
// النبذة. كل حقل يُحفظ فور تعديله كما في TGParty (لا زر تأكيد عام)،
// والحفظ يمر بعقد الويب الحالي: onSave في main يرسل PATCH /profile
// (name/bio/avatarUrl/birthday/gender/countryName) ورفع الصورة عبر
// ImageKit كما كان. لا صف جنس في صفحة تعديل TGParty (الجنس في
// first_info فقط)؛ قيمته تمر كما هي حتى يقبل Worker الحفظ.
// الغلاف/الصور المتعددة (multi_images) لا مصدر لها في Worker الحالي:
// profiles.cover_key موجود ويُقرأ في البروفايل العام، لكن PATCH
// /profile وGET /auth/me لا يحملانه، فبلاطة الغلاف وصفحة الصور
// مرسومتان بشكل TGParty وتُعلمان المستخدم أن التفعيل من الخادم.

import 'dart:convert';

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:happy_live/widgets/happy_network_image.dart';
import 'package:happy_live/widgets/square_country_flag.dart';
import 'package:http/http.dart' as http;
import 'package:image_cropper/image_cropper.dart';
import 'package:image_picker/image_picker.dart';

import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';

// مقاييس TGParty (AppSpace/AppRadius/AppSize في mobile/lib/src/core/ui).
const double _spaceSm = 8;
const double _spaceMd = 12;
const double _spaceLg = 16;
const double _radiusLg = 16;
const double _radiusSheet = 24;

const List<String> _countryEntries = [
  'SOUTH_ARABIA|South Arabia|الجنوب العربي',
  '🇰🇼|Kuwait|الكويت',
  '🇦🇪|United Arab Emirates|الإمارات العربية المتحدة',
  '🇶🇦|Qatar|قطر',
  '🇲🇦|Morocco|المغرب',
  '🇪🇬|Egypt|مصر',
  '🇸🇾|Syria|سوريا',
  '🇹🇷|Turkey|تركيا',
  '🇩🇿|Algeria|الجزائر',
  '🇧🇭|Bahrain|البحرين',
  '🇮🇶|Iraq|العراق',
  '🇯🇴|Jordan|الأردن',
  '🇱🇧|Lebanon|لبنان',
  '🇴🇲|Oman|عُمان',
  '🇵🇰|Pakistan|باكستان',
  '🇵🇸|Palestine|فلسطين',
  '🇸🇩|Sudan|السودان',
  '🇾🇪|Yemen|اليمن',
  '🇸🇦|Saudi Arabia|السعودية',
];

String _countryFlag(String name) {
  final value = name.trim();
  if (value == 'دولة الجنوب العربي' ||
      value == 'الجنوب العربي' ||
      value == 'South Arabia') {
    return 'SOUTH_ARABIA';
  }
  for (final entry in _countryEntries) {
    final parts = entry.split('|');
    if (parts.length == 3 && (parts[1] == value || parts[2] == value)) {
      return parts[0];
    }
  }
  return '';
}

String countryFlagForProfileName(String name) => _countryFlag(name);

class EditProfileData {
  final String name, bio, birthDate, gender, country;
  final String? avatarUrl;
  const EditProfileData({
    required this.name,
    required this.bio,
    required this.birthDate,
    required this.gender,
    required this.country,
    this.avatarUrl,
  });
}

class EditProfilePage extends StatefulWidget {
  final String apiBase, accessToken;
  final String avatarUrl, name, bio, birthDate, gender, country;
  final bool canChangeGender, canChangeCountry;
  final List<String> genders, countries;
  final VoidCallback? onAvatarTap, onBack;
  final Future<void> Function(EditProfileData)? onSave;

  const EditProfilePage({
    super.key,
    required this.apiBase,
    required this.accessToken,
    required this.avatarUrl,
    required this.name,
    this.bio = '',
    this.birthDate = '2000-01-01',
    this.gender = 'ذكر',
    this.country = 'Saudi Arabia',
    this.canChangeGender = true,
    this.canChangeCountry = true,
    this.genders = const ['ذكر', 'أنثى'],
    this.countries = const [],
    this.onAvatarTap,
    this.onBack,
    this.onSave,
  });

  @override
  State<EditProfilePage> createState() => _EditProfilePageState();
}

class _EditProfilePageState extends State<EditProfilePage> {
  late String _name = widget.name;
  late String _bio = widget.bio;
  late String _birth = widget.birthDate;
  late String _country = widget.country;
  late String _avatarUrl = widget.avatarUrl;
  bool _uploading = false;
  final _picker = ImagePicker();

  void _message(String value) {
    if (mounted) {
      showCenteredNotification(
        context,
        SnackBar(content: Text(value), behavior: SnackBarBehavior.floating),
      );
    }
  }

  /// حفظ فوري لكل حقل كما في TGParty: تُرسل البيانات كاملة بعقد
  /// PATCH /profile الحالي (onSave في main). المستدعي الحالي يغلق
  /// الصفحة بعد نجاح الحفظ (بقايا زر التأكيد القديم)؛ صفحة TGParty
  /// تبقى مفتوحة، فتُدفع طبقة شفافة أثناء الحفظ يستهلكها إغلاق
  /// المستدعي إن حدث، وتُزال هنا إن لم يحدث (رفض/خطأ).
  Future<void> _save() async {
    final callback = widget.onSave;
    if (callback == null || !mounted) return;
    final navigator = Navigator.of(context);
    final guard = PageRouteBuilder<void>(
      opaque: false,
      barrierDismissible: false,
      barrierColor: Colors.transparent,
      pageBuilder: (_, __, ___) => const SizedBox.shrink(),
    );
    navigator.push(guard);
    try {
      await callback(EditProfileData(
        name: _name.trim(),
        bio: _bio.trim(),
        birthDate: _birth,
        gender: widget.gender,
        country: _country,
        // Worker يقبل null ولا يقبل سلسلة فارغة لرابط الصورة.
        avatarUrl: _avatarUrl.trim().isEmpty ? null : _avatarUrl.trim(),
      ));
    } finally {
      if (guard.isActive) navigator.removeRoute(guard);
    }
  }

  // ---------- الصورة (AppPhotoEditor + ورقة خيارات TGParty) ----------

  Future<void> _chooseAvatar() async {
    if (widget.onAvatarTap != null) {
      widget.onAvatarTap!();
      return;
    }
    final choice = await _optionsSheet(
      // ProfileSizeHint.avatar(): الحجم المفضل 512×512، مربع (يظهر دائريًا)
      subtitle: 'الحجم المفضل 512×512، مربع (يظهر دائريًا)',
      options: const [
        (Icons.photo_camera_outlined, 'التقاط صورة', 'camera'),
        (Icons.photo_library_outlined, 'الاختيار من الألبوم', 'album'),
      ],
    );
    if (choice == null || !mounted) return;
    await _pickAvatarImage(
        choice == 'camera' ? ImageSource.camera : ImageSource.gallery);
  }

  /// ورقة خيارات TGParty (showAppOptionsSheet): مقبض، سطر توضيحي،
  /// ثم صفوف أيقونة + عنوان.
  Future<String?> _optionsSheet({
    String? subtitle,
    required List<(IconData, String, String)> options,
  }) {
    return showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: Container(
          decoration: BoxDecoration(
            color: HL.card,
            borderRadius:
                const BorderRadius.vertical(top: Radius.circular(_radiusSheet)),
          ),
          child: SafeArea(
            top: false,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const SizedBox(height: _spaceSm),
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: HL.borderStrong,
                      borderRadius: BorderRadius.circular(999),
                    ),
                  ),
                ),
                const SizedBox(height: _spaceMd),
                if (subtitle != null)
                  Padding(
                    padding: const EdgeInsetsDirectional.fromSTEB(
                        _spaceLg, 0, _spaceLg, _spaceSm),
                    child: Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: Text(subtitle,
                          style:
                              TextStyle(color: HL.textSecondary, fontSize: 13)),
                    ),
                  ),
                for (final (icon, label, value) in options)
                  InkWell(
                    onTap: () => Navigator.pop(sheetContext, value),
                    child: Padding(
                      padding: const EdgeInsetsDirectional.symmetric(
                          horizontal: _spaceLg, vertical: _spaceMd),
                      child: Row(children: [
                        Icon(icon, size: 24, color: HL.icon),
                        const SizedBox(width: _spaceMd),
                        Text(label,
                            style: TextStyle(
                                color: HL.text,
                                fontSize: 15,
                                fontWeight: FontWeight.w500)),
                      ]),
                    ),
                  ),
                const SizedBox(height: _spaceMd),
              ],
            ),
          ),
        ),
      ),
    );
  }

  // Force uploaded GIF avatars to repeat forever, even when the source GIF
  // was authored with a finite loop count or without a loop extension.
  List<int> _forceGifInfiniteLoop(List<int> source) {
    final bytes = List<int>.from(source);
    if (bytes.length < 13) return bytes;
    final signature = String.fromCharCodes(bytes.take(6));
    if (signature != 'GIF87a' && signature != 'GIF89a') return bytes;

    const marker = 'NETSCAPE2.0';
    final markerBytes = marker.codeUnits;
    for (var i = 0; i <= bytes.length - markerBytes.length - 9; i++) {
      var matches = true;
      for (var j = 0; j < markerBytes.length; j++) {
        if (bytes[i + j] != markerBytes[j]) {
          matches = false;
          break;
        }
      }
      if (matches &&
          i + 14 < bytes.length &&
          bytes[i + 11] == 0x03 &&
          bytes[i + 12] == 0x01) {
        // A loop count of zero means infinite repetition.
        bytes[i + 13] = 0;
        bytes[i + 14] = 0;
        return bytes;
      }
    }

    // Add the standard looping application extension after the global
    // color table (if present), before the first frame/extension block.
    final packed = bytes[10];
    var insertAt = 13;
    if ((packed & 0x80) != 0) {
      insertAt += 3 * (1 << ((packed & 0x07) + 1));
    }
    if (insertAt > bytes.length) return bytes;
    final loopExtension = <int>[
      0x21,
      0xFF,
      0x0B,
      ...markerBytes,
      0x03,
      0x01,
      0x00,
      0x00,
      0x00,
    ];
    bytes.insertAll(insertAt, loopExtension);
    return bytes;
  }

  Future<void> _pickAvatarImage(ImageSource source) async {
    try {
      // بلا ضغط عند الالتقاط حتى لا تُعاد كتابة GIF المتحركة؛
      // القص والضغط بعدها كما في TGParty.
      final file = await _picker.pickImage(source: source);
      if (file == null) return;
      final bytes = await file.readAsBytes();
      final signature =
          bytes.length >= 6 ? String.fromCharCodes(bytes.take(6)) : '';
      if (signature == 'GIF87a' || signature == 'GIF89a') {
        await _uploadAvatar(_forceGifInfiniteLoop(bytes),
            'happy-avatar-${DateTime.now().millisecondsSinceEpoch}.gif');
        return;
      }
      if (!mounted) return;
      final cropped = await ImageCropper().cropImage(
        sourcePath: file.path,
        aspectRatio: const CropAspectRatio(ratioX: 1, ratioY: 1),
        compressFormat: ImageCompressFormat.jpg,
        compressQuality: 90,
        maxWidth: 1200,
        maxHeight: 1200,
        uiSettings: [
          AndroidUiSettings(
            toolbarTitle: 'الصورة',
            toolbarColor: HL.header,
            toolbarWidgetColor: HL.onHeader,
            activeControlsWidgetColor: HL.primary,
            initAspectRatio: CropAspectRatioPreset.square,
            lockAspectRatio: true,
            aspectRatioPresets: [CropAspectRatioPreset.square],
          ),
          IOSUiSettings(
            title: 'الصورة',
            aspectRatioLockEnabled: true,
            resetAspectRatioEnabled: false,
            aspectRatioPresets: [CropAspectRatioPreset.square],
          ),
          WebUiSettings(
            context: context,
            presentStyle: WebPresentStyle.dialog,
            dragMode: WebDragMode.move,
            initialAspectRatio: 1,
            guides: true,
            center: true,
            cropBoxMovable: true,
            cropBoxResizable: false,
            movable: true,
            zoomable: true,
            zoomOnTouch: true,
            zoomOnWheel: true,
            rotatable: true,
          ),
        ],
      );
      if (cropped == null) return;
      await _uploadAvatar(await cropped.readAsBytes(),
          'happy-avatar-${DateTime.now().millisecondsSinceEpoch}.jpg');
    } catch (error) {
      _message(error.toString().replaceFirst('Exception: ', ''));
    }
  }

  Future<void> _uploadAvatar(List<int> bytes, String fileName) async {
    if (mounted) setState(() => _uploading = true);
    try {
      final auth = await http.get(
        Uri.parse('${widget.apiBase}/imagekit/auth'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 20));
      if (auth.statusCode != 200) {
        final body = jsonDecode(auth.body);
        throw Exception(body['error'] == 'imagekit_not_configured'
            ? 'رفع الصور غير مفعّل في الخادم بعد'
            : 'تعذر تجهيز رفع الصورة');
      }
      final credentials = jsonDecode(auth.body) as Map<String, dynamic>;
      final request = http.MultipartRequest(
        'POST',
        Uri.parse('https://upload.imagekit.io/api/v1/files/upload'),
      );
      request.fields.addAll({
        'fileName': fileName,
        'publicKey': credentials['publicKey'].toString(),
        'signature': credentials['signature'].toString(),
        'token': credentials['token'].toString(),
        'expire': credentials['expire'].toString(),
        'folder': '/happy-live/avatars',
        'useUniqueFileName': 'true',
      });
      request.files.add(http.MultipartFile.fromBytes(
        'file',
        bytes,
        filename: fileName,
      ));
      final streamed =
          await request.send().timeout(const Duration(seconds: 60));
      final response = await http.Response.fromStream(streamed);
      if (response.statusCode < 200 || response.statusCode >= 300) {
        throw Exception('تعذر رفع الصورة، حاول مرة أخرى');
      }
      final result = jsonDecode(response.body) as Map<String, dynamic>;
      final url = (result['url'] ?? '').toString();
      if (url.isEmpty) throw Exception('لم يرجع خادم الصور رابط الصورة');
      if (mounted) setState(() => _avatarUrl = url);
      await _save();
    } catch (error) {
      _message(error.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  // ---------- الاسم / النبذة (EditInfoScreen في TGParty) ----------

  Future<void> _editNameOrBio({required bool isUsername}) async {
    final controller = TextEditingController(text: isUsername ? _name : _bio);
    // TGParty: النبذة حتى 200 حرف، وWorker الحالي يقبل 100 فقط.
    final maxLength = isUsername ? 30 : 100;
    final saved = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: Padding(
          padding: EdgeInsets.only(
              bottom: MediaQuery.of(sheetContext).viewInsets.bottom),
          child: Container(
            padding: const EdgeInsets.fromLTRB(_spaceLg, _spaceLg, _spaceLg, 0),
            decoration: BoxDecoration(
              color: HL.card,
              borderRadius:
                  const BorderRadius.vertical(top: Radius.circular(_radiusLg)),
            ),
            child: SafeArea(
              top: false,
              child: StatefulBuilder(
                builder: (context, setSheetState) {
                  final active = controller.text.isNotEmpty;
                  return Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Expanded(
                            child: Text(
                              isUsername ? 'تغيير الاسم' : 'تعديل النبذة',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                  color: HL.text,
                                  fontSize: 18,
                                  fontWeight: FontWeight.bold),
                            ),
                          ),
                          GestureDetector(
                            onTap: () => Navigator.pop(sheetContext),
                            child: Container(
                              width: 25,
                              height: 25,
                              decoration: BoxDecoration(
                                color: HL.surfaceAlt,
                                borderRadius: BorderRadius.circular(5),
                              ),
                              child: Icon(Icons.close,
                                  color: HL.textSecondary, size: 18),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      Text(
                        isUsername ? 'الاسم' : 'النبذة',
                        style: TextStyle(
                            color: HL.textSecondary,
                            fontSize: 14,
                            fontWeight: FontWeight.bold),
                      ),
                      TextField(
                        controller: controller,
                        autofocus: true,
                        maxLines: isUsername ? 1 : 2,
                        minLines: 1,
                        maxLength: maxLength,
                        onChanged: (_) => setSheetState(() {}),
                        style: TextStyle(color: HL.text, fontSize: 15),
                        cursorColor: HL.primary,
                        decoration: InputDecoration(
                          contentPadding: EdgeInsets.zero,
                          filled: true,
                          fillColor: HL.card,
                          border: UnderlineInputBorder(
                              borderSide: BorderSide(color: HL.primary)),
                          enabledBorder: UnderlineInputBorder(
                              borderSide: BorderSide(color: HL.primary)),
                          focusedBorder: UnderlineInputBorder(
                              borderSide: BorderSide(color: HL.primary)),
                        ),
                      ),
                      const SizedBox(height: 20),
                      Align(
                        alignment: Alignment.bottomRight,
                        child: GestureDetector(
                          onTap: active
                              ? () =>
                                  Navigator.pop(sheetContext, controller.text)
                              : null,
                          child: Container(
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              shape: BoxShape.circle,
                              color: active ? HL.primary : HL.surfaceAlt,
                            ),
                            child: Icon(Icons.check,
                                color: HL.onPrimary, size: 28),
                          ),
                        ),
                      ),
                      const SizedBox(height: 16),
                    ],
                  );
                },
              ),
            ),
          ),
        ),
      ),
    );
    controller.dispose();
    if (saved == null || !mounted) return;
    final value = saved.trim();
    if (isUsername && (value.length < 2 || value.length > 30)) {
      _message('الاسم يجب أن يكون بين حرفين و30 حرفًا');
      return;
    }
    setState(() {
      if (isUsername) {
        _name = value;
      } else {
        _bio = value;
      }
    });
    await _save();
  }

  // ---------- تاريخ الميلاد (birthdayEditRow + AppDatePicker) ----------

  bool _isUnderAge(DateTime birthDate) {
    final today = DateTime.now();
    final age = today.year - birthDate.year;
    if (birthDate.month > today.month ||
        (birthDate.month == today.month && birthDate.day > today.day)) {
      return age - 1 < 18;
    }
    return age < 18;
  }

  Future<void> _pickBirthday() async {
    var value = DateTime.tryParse(_birth) ?? DateTime.now();
    final picked = await showModalBottomSheet<DateTime>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (sheetContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: Container(
          decoration: BoxDecoration(
            color: HL.card,
            borderRadius:
                const BorderRadius.vertical(top: Radius.circular(_radiusSheet)),
          ),
          child: SafeArea(
            top: false,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const SizedBox(height: _spaceSm),
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: HL.borderStrong,
                      borderRadius: BorderRadius.circular(999),
                    ),
                  ),
                ),
                const SizedBox(height: _spaceMd),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: _spaceSm),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      TextButton(
                        onPressed: () => Navigator.pop(sheetContext),
                        child: Text('إلغاء',
                            style: TextStyle(color: HL.textSecondary)),
                      ),
                      Flexible(
                        child: Text(
                          'تعديل تاريخ الميلاد',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                              color: HL.text,
                              fontSize: 16,
                              fontWeight: FontWeight.bold),
                        ),
                      ),
                      TextButton(
                        onPressed: () => Navigator.pop(sheetContext, value),
                        child:
                            Text('تأكيد', style: TextStyle(color: HL.primary)),
                      ),
                    ],
                  ),
                ),
                SizedBox(
                  height: 220,
                  child: CupertinoTheme(
                    data: CupertinoThemeData(
                      brightness: HL.background.computeLuminance() < 0.5
                          ? Brightness.dark
                          : Brightness.light,
                      textTheme: CupertinoTextThemeData(
                        dateTimePickerTextStyle: TextStyle(
                            color: HL.text,
                            fontSize: 16,
                            fontWeight: FontWeight.w500),
                      ),
                    ),
                    child: CupertinoDatePicker(
                      mode: CupertinoDatePickerMode.date,
                      initialDateTime: value,
                      onDateTimeChanged: (date) => value = date,
                    ),
                  ),
                ),
                const SizedBox(height: _spaceLg),
              ],
            ),
          ),
        ),
      ),
    );
    if (picked == null || !mounted) return;
    if (_isUnderAge(picked)) {
      _message('عذرًا، لا يمكنك استخدام هذا التطبيق لأنك دون 18 عامًا');
      return;
    }
    final month = picked.month.toString().padLeft(2, '0');
    final day = picked.day.toString().padLeft(2, '0');
    setState(() => _birth = '${picked.year}-$month-$day');
    await _save();
  }

  // ---------- البلد (countryEditRow + CountryPickerPage) ----------

  Future<void> _pickCountry() async {
    if (!widget.canChangeCountry) {
      _message('غير قابلة للتعديل');
      return;
    }
    final picked = await Navigator.of(context).push<String>(
      MaterialPageRoute(
        builder: (_) => _CountryPickerPage(current: _country),
      ),
    );
    if (picked == null || !mounted || picked == _country) return;
    setState(() => _country = picked);
    await _save();
  }

  // ---------- الغلاف (AppCoverEditor + AddMultiPicture) ----------

  void _openCover() {
    Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => _CoverPicturesPage(
          name: _name,
          bio: _bio,
          avatarUrl: _avatarUrl,
          onBasicInfoTap: () => Navigator.of(context).pop(),
          onTileTap: () => _message('تغيير صور الغلاف غير مفعّل في الخادم بعد'),
        ),
      ),
    );
  }

  // ---------- الشكل ----------

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.header,
          foregroundColor: HL.onHeader,
          elevation: 0,
          scrolledUnderElevation: 0,
          centerTitle: true,
          leading: IconButton(
            onPressed: widget.onBack ?? () => Navigator.maybePop(context),
            icon: const Icon(Icons.arrow_forward_ios, size: 20.5),
          ),
          title: Text(
            'تعديل الملف الشخصي',
            style: TextStyle(
                color: HL.onHeader, fontSize: 16, fontWeight: FontWeight.w600),
          ),
        ),
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(_spaceLg),
          child: Column(
            children: [
              _photoEditor(),
              const SizedBox(height: _spaceLg),
              _coverEditor(),
              const SizedBox(height: _spaceLg),
              _section([
                _row(
                  title: 'الاسم',
                  value: _name,
                  onTap: () => _editNameOrBio(isUsername: true),
                ),
                _row(
                  title: 'تاريخ الميلاد',
                  value: _birth,
                  onTap: _pickBirthday,
                ),
                _row(
                  title: 'البلد',
                  trailing: SquareCountryFlag(_countryFlag(_country), size: 24),
                  onTap: _pickCountry,
                ),
                _row(
                  title: 'النبذة',
                  value: _bio,
                  onTap: () => _editNameOrBio(isUsername: false),
                ),
              ]),
            ],
          ),
        ),
      ),
    );
  }

  /// AppPhotoEditor: صورة دائرية 96 وزر كاميرا صغير في زاويتها.
  Widget _photoEditor() {
    const size = 96.0;
    const cornerSize = 18.0 + _spaceMd;
    return Semantics(
      button: true,
      label: 'تغيير صورة الملف الشخصي',
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: _uploading ? null : _chooseAvatar,
        child: SizedBox(
          width: size,
          height: size,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              Positioned.fill(
                child: ClipOval(
                  child: Stack(
                    fit: StackFit.expand,
                    children: [
                      if (_avatarUrl.trim().isNotEmpty)
                        HappyNetworkImage(_avatarUrl,
                            fit: BoxFit.cover,
                            errorBuilder: (_, __, ___) => _avatarFallback())
                      else
                        _avatarFallback(),
                      if (_uploading)
                        ColoredBox(
                          color: const Color(0x66000000),
                          child: Center(
                              child:
                                  CircularProgressIndicator(color: HL.primary)),
                        ),
                    ],
                  ),
                ),
              ),
              PositionedDirectional(
                end: 0,
                bottom: 0,
                child: Container(
                  width: cornerSize,
                  height: cornerSize,
                  decoration: BoxDecoration(
                    color: HL.primary,
                    shape: BoxShape.circle,
                    border: Border.all(color: HL.card, width: 2),
                  ),
                  child: Icon(Icons.photo_camera_outlined,
                      size: 18, color: HL.onPrimary),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _avatarFallback() => Container(
        color: HL.surfaceAlt,
        child: Icon(Icons.person, color: HL.faint, size: 40),
      );

  /// AppCoverEditor: بلاطة عريضة 120 بأيقونة كاميرا وعنوانها.
  Widget _coverEditor() {
    return Semantics(
      button: true,
      label: 'تغيير الغلاف',
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: _openCover,
        child: Container(
          height: 120,
          width: double.infinity,
          clipBehavior: Clip.antiAlias,
          decoration: BoxDecoration(
            color: HL.card,
            borderRadius: BorderRadius.circular(_radiusLg),
            border: Border.all(color: HL.border),
          ),
          child: Center(
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.photo_camera_outlined,
                    size: 24, color: HL.textSecondary),
                const SizedBox(width: _spaceSm),
                Text(
                  'تغيير الغلاف',
                  style: TextStyle(
                      color: HL.textSecondary,
                      fontSize: 14,
                      fontWeight: FontWeight.w500),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// AppSection: بطاقة صفوف بفواصل شعرية بينها.
  Widget _section(List<Widget> children) {
    return Container(
      width: double.infinity,
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: HL.card,
        borderRadius: BorderRadius.circular(_radiusLg),
        border: Border.all(color: HL.border),
      ),
      child: Column(
        children: [
          for (var i = 0; i < children.length; i++) ...[
            if (i > 0) Divider(height: 1, thickness: 1, color: HL.border),
            children[i],
          ],
        ],
      ),
    );
  }

  /// AppListRow بصيغة _RowEditInfo: عنوان، قيمة أو علم في النهاية، شيفرون.
  Widget _row({
    required String title,
    String? value,
    Widget? trailing,
    VoidCallback? onTap,
  }) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsetsDirectional.symmetric(
            horizontal: _spaceLg, vertical: _spaceMd),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  title,
                  style: TextStyle(
                      color: HL.text,
                      fontSize: 15,
                      fontWeight: FontWeight.w500),
                ),
              ),
              if (value != null && value.isNotEmpty) ...[
                const SizedBox(width: _spaceSm),
                Flexible(
                  child: Text(
                    value,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.end,
                    style: TextStyle(color: HL.textSecondary, fontSize: 14),
                  ),
                ),
              ],
              if (trailing != null) ...[
                const SizedBox(width: _spaceSm),
                trailing,
              ],
              if (onTap != null) ...[
                const SizedBox(width: _spaceSm),
                Icon(Icons.chevron_left, size: 12, color: HL.textSecondary),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// صفحة اختيار البلد كما في TGParty (CountryPickerPage): تنبيه، بحث،
/// صفوف علم 35 + اسم، والمختار بعلامة، وزر حفظ أسفل الصفحة.
/// ترجع اسم البلد الإنجليزي (عقد countryName الحالي) أو null.
class _CountryPickerPage extends StatefulWidget {
  final String current;
  const _CountryPickerPage({required this.current});

  @override
  State<_CountryPickerPage> createState() => _CountryPickerPageState();
}

class _CountryPickerPageState extends State<_CountryPickerPage> {
  final _search = TextEditingController();
  late String _selected = widget.current;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  List<List<String>> get _visible {
    final entries = [
      for (final entry in _countryEntries) entry.split('|'),
    ]..sort((a, b) {
        if (a[0] == 'SOUTH_ARABIA') return -1;
        if (b[0] == 'SOUTH_ARABIA') return 1;
        return a[1].compareTo(b[1]);
      });
    final q = _search.text.trim().toLowerCase();
    if (q.isEmpty) {
      // البلد المختار أول القائمة حتى يظهر على الشاشة.
      final picked = entries.where((e) => e[1] == _selected).toList();
      return [...picked, ...entries.where((e) => e[1] != _selected)];
    }
    return entries
        .where((e) =>
            e[1].toLowerCase().contains(q) ||
            e[2].contains(_search.text.trim()))
        .toList();
  }

  @override
  Widget build(BuildContext context) {
    final shown = _visible;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.header,
          foregroundColor: HL.onHeader,
          elevation: 0,
          scrolledUnderElevation: 0,
          centerTitle: true,
          leading: IconButton(
            onPressed: () => Navigator.maybePop(context),
            icon: const Icon(Icons.arrow_forward_ios, size: 20.5),
          ),
          title: Text(
            'اختر البلد',
            style: TextStyle(
                color: HL.onHeader, fontSize: 16, fontWeight: FontWeight.w600),
          ),
        ),
        body: Column(
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 15),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  'يمكن اختيار الدولة مرة واحدة فقط ولا يمكن تعديلها بعد '
                  'الاختيار. يرجى اختيار دولتك بعناية.',
                  style: TextStyle(color: HL.text, fontSize: 14),
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 15, vertical: 10),
              child: TextField(
                controller: _search,
                onChanged: (_) => setState(() {}),
                style: TextStyle(color: HL.text),
                cursorColor: HL.primary,
                decoration: InputDecoration(
                  hintText: 'ابحث عن دولة',
                  hintStyle: TextStyle(color: HL.faint),
                  prefixIcon: Icon(Icons.search, color: HL.textSecondary),
                  filled: true,
                  fillColor: HL.surfaceAlt,
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(14),
                    borderSide: BorderSide.none,
                  ),
                  contentPadding: const EdgeInsets.symmetric(vertical: 10),
                ),
              ),
            ),
            Expanded(
              child: ListView.builder(
                keyboardDismissBehavior:
                    ScrollViewKeyboardDismissBehavior.onDrag,
                itemCount: shown.length,
                itemBuilder: (_, index) {
                  final parts = shown[index];
                  final selected = parts[1] == _selected;
                  return InkWell(
                    onTap: () => setState(() => _selected = parts[1]),
                    child: Padding(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 15, vertical: 10),
                      child: Row(
                        children: [
                          SizedBox(
                            width: 35,
                            height: 35,
                            child: Center(
                              child: SquareCountryFlag(parts[0], size: 35),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Text(
                              parts[2],
                              style: TextStyle(
                                fontSize: 15,
                                fontWeight: FontWeight.w600,
                                color: selected ? HL.primary : HL.textSecondary,
                              ),
                            ),
                          ),
                          if (selected)
                            Icon(Icons.check_circle,
                                color: HL.primary, size: 22),
                        ],
                      ),
                    ),
                  );
                },
              ),
            ),
          ],
        ),
        bottomNavigationBar: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 70, vertical: 30),
          child: Builder(builder: (context) {
            // TGParty: زر الحفظ معطّل حتى يُختار بلد من القائمة.
            final enabled =
                _countryEntries.any((e) => e.split('|')[1] == _selected);
            return GestureDetector(
              onTap: enabled ? () => Navigator.pop(context, _selected) : null,
              child: Container(
                height: 48,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: enabled ? HL.primary : HL.surfaceAlt,
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Text(
                  'حفظ',
                  style: TextStyle(
                      color: enabled ? HL.onPrimary : HL.faint,
                      fontSize: 16,
                      fontWeight: FontWeight.w700),
                ),
              ),
            );
          }),
        ),
      ),
    );
  }
}

/// صفحة صور الغلاف كما في TGParty (AddMultiPicture): شبكة 6 بلاطات
/// (صورة الغلاف/الحياة/السفر) ثم «المعلومات الأساسية». لا مصدر
/// لصور الغلاف في Worker الحالي، فالبلاطات فارغة والنقر عليها
/// يُعلم المستخدم أن التفعيل من الخادم.
class _CoverPicturesPage extends StatelessWidget {
  final String name, bio, avatarUrl;
  final VoidCallback onBasicInfoTap, onTileTap;
  const _CoverPicturesPage({
    required this.name,
    required this.bio,
    required this.avatarUrl,
    required this.onBasicInfoTap,
    required this.onTileTap,
  });

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.header,
          foregroundColor: HL.onHeader,
          elevation: 0,
          scrolledUnderElevation: 0,
          centerTitle: true,
          leading: IconButton(
            onPressed: () => Navigator.maybePop(context),
            icon: const Icon(Icons.arrow_forward_ios, size: 20.5),
          ),
          title: Text(
            'المعلومات الشخصية',
            style: TextStyle(
                color: HL.onHeader, fontSize: 16, fontWeight: FontWeight.w600),
          ),
        ),
        body: SingleChildScrollView(
          padding: const EdgeInsets.symmetric(
              horizontal: _spaceMd, vertical: _spaceMd),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              AspectRatio(
                aspectRatio: 1,
                child: Column(
                  children: [
                    Expanded(
                      flex: 2,
                      child: Row(
                        children: [
                          Expanded(
                            flex: 2,
                            child: _tile(
                                label: 'صورة الغلاف',
                                topThree: true,
                                isLarge: true),
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Column(
                              children: [
                                Expanded(
                                    child:
                                        _tile(label: 'الحياة', topThree: true)),
                                const SizedBox(height: 8),
                                Expanded(
                                    child:
                                        _tile(label: 'السفر', topThree: true)),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 8),
                    Expanded(
                      child: Row(
                        children: [
                          Expanded(child: _tile()),
                          const SizedBox(width: 8),
                          Expanded(child: _tile()),
                          const SizedBox(width: 8),
                          Expanded(child: _tile()),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 15),
              Text(
                'المعلومات الأساسية',
                style: TextStyle(color: HL.textSecondary, fontSize: 14),
              ),
              const SizedBox(height: 8),
              GestureDetector(
                onTap: onBasicInfoTap,
                child: Container(
                  width: double.infinity,
                  clipBehavior: Clip.antiAlias,
                  decoration: BoxDecoration(
                    color: HL.card,
                    borderRadius: BorderRadius.circular(_radiusLg),
                    border: Border.all(color: HL.border),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Row(
                      children: [
                        const SizedBox(width: 10),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const SizedBox(height: 5),
                              Row(
                                children: [
                                  ClipOval(
                                    child: SizedBox(
                                      width: 50,
                                      height: 50,
                                      child: avatarUrl.trim().isNotEmpty
                                          ? HappyNetworkImage(avatarUrl,
                                              fit: BoxFit.cover,
                                              errorBuilder: (_, __, ___) =>
                                                  _miniFallback())
                                          : _miniFallback(),
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Text(
                                      name,
                                      style: TextStyle(
                                          color: HL.text,
                                          fontSize: 15,
                                          fontWeight: FontWeight.bold),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 15),
                              Text(
                                bio.isNotEmpty
                                    ? bio
                                    : 'هذا الشخص كسول جدًا. لم يُكتب شيء',
                                style: TextStyle(
                                    color: bio.isNotEmpty
                                        ? HL.text
                                        : HL.textSecondary,
                                    fontSize: 15),
                              ),
                              const SizedBox(height: 5),
                            ],
                          ),
                        ),
                        Icon(Icons.arrow_forward_ios,
                            size: 16, color: HL.textSecondary),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _miniFallback() => Container(
        color: HL.surfaceAlt,
        child: Icon(Icons.person, color: HL.faint, size: 24),
      );

  Widget _tile(
      {String label = '', bool topThree = false, bool isLarge = false}) {
    return GestureDetector(
      onTap: onTileTap,
      child: Stack(
        fit: StackFit.expand,
        children: [
          Container(
            decoration: BoxDecoration(
              color: HL.card,
              borderRadius: BorderRadius.circular(8),
              border: Border.all(color: HL.border),
            ),
            child: Center(
              child: Icon(
                Icons.add,
                size: 25,
                color: topThree
                    ? HL.primary
                    : HL.textSecondary.withValues(alpha: 0.45),
              ),
            ),
          ),
          if (topThree)
            PositionedDirectional(
              bottom: 0,
              start: 0,
              child: Container(
                decoration: BoxDecoration(
                  color: HL.primary,
                  borderRadius: const BorderRadiusDirectional.only(
                    topEnd: Radius.circular(8),
                    bottomStart: Radius.circular(8),
                  ),
                ),
                child: Padding(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 5, vertical: 3),
                  child: Text(
                    label,
                    style: TextStyle(color: HL.onPrimary, fontSize: 10),
                  ),
                ),
              ),
            ),
          if (isLarge && topThree)
            PositionedDirectional(
              top: 0,
              end: 0,
              child: Container(
                height: 30,
                width: 10,
                decoration: BoxDecoration(
                  color: HL.primary,
                  borderRadius: const BorderRadiusDirectional.only(
                    topEnd: Radius.circular(8),
                    bottomStart: Radius.circular(8),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
