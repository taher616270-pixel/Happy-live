import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';

import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';
import '../widgets/happy_network_image.dart';

/// TGParty "Tell us about yourself" (AddInformationPage): shown once right after a new account is created,
/// before the app opens. Photo, full name, gender, birthday and country, saved on the Happy Live server
/// (`PATCH /profile`, photo through the same ImageKit upload the edit-profile page uses).
class FirstInfoPage extends StatefulWidget {
  const FirstInfoPage({
    super.key,
    required this.apiBase,
    required this.accessToken,
    required this.next,
    this.initialName = '',
    this.initialAvatarUrl = '',
  });

  final String apiBase;
  final String accessToken;
  final String initialName;
  final String initialAvatarUrl;

  /// The app's home, built with the name the person saved.
  final Widget Function(String name) next;

  @override
  State<FirstInfoPage> createState() => _FirstInfoPageState();
}

const List<String> _countries = [
  'الجنوب العربي', 'اليمن', 'السعودية', 'الكويت', 'الإمارات العربية المتحدة', 'قطر', 'البحرين', 'عُمان',
  'العراق', 'الأردن', 'سوريا', 'لبنان', 'فلسطين', 'مصر', 'السودان', 'المغرب', 'الجزائر', 'تركيا', 'باكستان',
];

class _FirstInfoPageState extends State<FirstInfoPage> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _name = TextEditingController(text: widget.initialName);
  late String _avatarUrl = widget.initialAvatarUrl;
  String _gender = '';
  String _birthday = '';
  String _country = '';
  bool _uploading = false, _saving = false, _photoUnavailable = false;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  void _toast(String text) =>
      showCenteredNotification(context, SnackBar(content: Text(text), behavior: SnackBarBehavior.floating));

  Future<void> _choosePhoto() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      backgroundColor: HL.card,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      builder: (sheet) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const SizedBox(height: 10),
              Container(width: 40, height: 4, decoration: BoxDecoration(color: HL.border, borderRadius: BorderRadius.circular(2))),
              const SizedBox(height: 8),
              ListTile(
                leading: Icon(Icons.photo_camera_outlined, color: HL.primary),
                title: Text('التقاط صورة', style: TextStyle(color: HL.text)),
                onTap: () => Navigator.pop(sheet, ImageSource.camera),
              ),
              ListTile(
                leading: Icon(Icons.photo_library_outlined, color: HL.primary),
                title: Text('اختيار من الألبوم', style: TextStyle(color: HL.text)),
                onTap: () => Navigator.pop(sheet, ImageSource.gallery),
              ),
              const SizedBox(height: 8),
            ],
          ),
        ),
      ),
    );
    if (source == null) return;
    try {
      final picked = await ImagePicker().pickImage(source: source, imageQuality: 85, maxWidth: 1200, maxHeight: 1200);
      if (picked == null) return;
      await _upload(await picked.readAsBytes(), 'happy-avatar-${DateTime.now().millisecondsSinceEpoch}.jpg');
    } catch (_) {
      _toast('تعذر فتح الصور، حاول مرة أخرى');
    }
  }

  Future<void> _upload(List<int> bytes, String fileName) async {
    setState(() => _uploading = true);
    try {
      final auth = await http.get(
        Uri.parse('${widget.apiBase}/imagekit/auth'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 20));
      if (auth.statusCode != 200) {
        final body = jsonDecode(auth.body);
        if (body is Map && body['error'] == 'imagekit_not_configured') {
          _photoUnavailable = true;
          throw Exception('رفع الصور غير مفعّل في الخادم بعد، تقدر تكمل بدون صورة');
        }
        throw Exception('تعذر تجهيز رفع الصورة');
      }
      final c = jsonDecode(auth.body) as Map<String, dynamic>;
      final request = http.MultipartRequest('POST', Uri.parse('https://upload.imagekit.io/api/v1/files/upload'));
      request.fields.addAll({
        'fileName': fileName,
        'publicKey': c['publicKey'].toString(),
        'signature': c['signature'].toString(),
        'token': c['token'].toString(),
        'expire': c['expire'].toString(),
        'folder': '/happy-live/avatars',
        'useUniqueFileName': 'true',
      });
      request.files.add(http.MultipartFile.fromBytes('file', bytes, filename: fileName));
      final response = await http.Response.fromStream(await request.send().timeout(const Duration(seconds: 60)));
      if (response.statusCode < 200 || response.statusCode >= 300) throw Exception('تعذر رفع الصورة، حاول مرة أخرى');
      final url = ((jsonDecode(response.body) as Map<String, dynamic>)['url'] ?? '').toString();
      if (url.isEmpty) throw Exception('لم يرجع خادم الصور رابط الصورة');
      if (mounted) setState(() => _avatarUrl = url);
    } catch (error) {
      _toast(error.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _pickBirthday() async {
    final d = await showDatePicker(
      context: context,
      initialDate: DateTime.tryParse(_birthday) ?? DateTime(2000, 1, 1),
      firstDate: DateTime(1940),
      lastDate: DateTime.now(),
    );
    if (d == null) return;
    setState(() => _birthday = '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}');
  }

  Future<void> _pickCountry() async {
    final value = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: HL.card,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      builder: (sheet) => Directionality(
        textDirection: TextDirection.rtl,
        child: SafeArea(
          child: ConstrainedBox(
            constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * .6),
            child: ListView(
              shrinkWrap: true,
              children: [
                for (final c in _countries)
                  ListTile(
                    title: Text(c, style: TextStyle(color: HL.text)),
                    trailing: c == _country ? Icon(Icons.check_rounded, color: HL.primary) : null,
                    onTap: () => Navigator.pop(sheet, c),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
    if (value != null) setState(() => _country = value);
  }

  Future<void> _submit() async {
    final name = _name.text.trim();
    if (name.isEmpty) return _toast('اكتب اسمك الكامل');
    if (_avatarUrl.isEmpty && !_photoUnavailable) return _toast('أضف صورتك الشخصية');
    if (_gender.isEmpty) return _toast('اختر الجنس');
    if (_birthday.isEmpty) return _toast('اختر تاريخ ميلادك');
    if (_country.isEmpty) return _toast('اختر دولتك');
    if (_formKey.currentState?.validate() == false) return;
    setState(() => _saving = true);
    try {
      final response = await http
          .patch(
            Uri.parse('${widget.apiBase}/profile'),
            headers: {'Authorization': 'Bearer ${widget.accessToken}', 'Content-Type': 'application/json'},
            body: jsonEncode({
              'name': name,
              if (_avatarUrl.isNotEmpty) 'avatarUrl': _avatarUrl,
              'birthday': _birthday,
              'gender': _gender,
              'countryName': _country,
            }),
          )
          .timeout(const Duration(seconds: 20));
      final payload = jsonDecode(response.body) as Map<String, dynamic>;
      if (response.statusCode != 200 || payload['ok'] != true) {
        throw Exception((payload['message'] ?? payload['error'] ?? 'تعذر حفظ بياناتك').toString());
      }
      final user = payload['user'] as Map<String, dynamic>? ?? const {};
      if (!mounted) return;
      _toast('تم حفظ بياناتك');
      Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(builder: (_) => widget.next((user['name'] ?? name).toString())),
      );
    } catch (error) {
      if (mounted) _toast(error.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  InputBorder _line(Color color) => UnderlineInputBorder(borderSide: BorderSide(color: color));

  Widget _selectField({required String label, required String hint, required String value, required VoidCallback onTap, IconData? icon}) {
    return InkWell(
      onTap: onTap,
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          labelStyle: TextStyle(color: HL.textSecondary, fontSize: 15),
          enabledBorder: _line(HL.border),
          focusedBorder: _line(HL.primary),
          suffixIcon: Icon(icon ?? Icons.keyboard_arrow_down_rounded, color: HL.textSecondary),
        ),
        child: Text(
          value.isEmpty ? hint : value,
          style: TextStyle(color: value.isEmpty ? HL.textSecondary : HL.text, fontSize: 15, fontWeight: FontWeight.w600),
        ),
      ),
    );
  }

  Widget _genderChip(String value, String label, IconData icon) {
    final selected = _gender == value;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _gender = value),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          height: 48,
          decoration: BoxDecoration(
            color: selected ? HL.primary.withOpacity(0.14) : HL.card,
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: selected ? HL.primary : HL.border, width: selected ? 1.4 : 1),
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icon, color: selected ? HL.primary : HL.textSecondary, size: 20),
              const SizedBox(width: 6),
              Text(label, style: TextStyle(color: selected ? HL.text : HL.textSecondary, fontWeight: FontWeight.w700)),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: PopScope(
        canPop: false,
        child: Scaffold(
          backgroundColor: HL.background,
          body: SafeArea(
            child: SingleChildScrollView(
              padding: const EdgeInsets.only(bottom: 32),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const SizedBox(height: 40),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 30),
                      child: Text('أهلاً 👋', style: TextStyle(color: HL.text, fontSize: 22, fontWeight: FontWeight.w800)),
                    ),
                    const SizedBox(height: 4),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 30),
                      child: Text(
                        'أخبرنا عنك قليلاً لنجهّز حسابك',
                        style: TextStyle(color: HL.text, fontSize: 14, fontWeight: FontWeight.w500),
                      ),
                    ),
                    const SizedBox(height: 32),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Center(child: _photo()),
                          const SizedBox(height: 28),
                          TextFormField(
                            controller: _name,
                            style: TextStyle(color: HL.text, fontSize: 15, fontWeight: FontWeight.w600),
                            cursorColor: HL.primary,
                            maxLength: 30,
                            decoration: InputDecoration(
                              labelText: 'الاسم الكامل',
                              labelStyle: TextStyle(color: HL.textSecondary, fontSize: 15),
                              counterText: '',
                              enabledBorder: _line(HL.border),
                              focusedBorder: _line(HL.primary),
                              errorBorder: InputBorder.none,
                            ),
                            validator: (v) => (v == null || v.trim().isEmpty) ? 'هذا الحقل مطلوب' : null,
                          ),
                          const SizedBox(height: 32),
                          Text('الجنس', style: TextStyle(color: HL.textSecondary, fontSize: 13)),
                          const SizedBox(height: 10),
                          Row(
                            children: [
                              _genderChip('male', 'ذكر', Icons.male_rounded),
                              const SizedBox(width: 12),
                              _genderChip('female', 'أنثى', Icons.female_rounded),
                            ],
                          ),
                          const SizedBox(height: 24),
                          _selectField(
                            label: 'تاريخ الميلاد',
                            hint: 'اختر تاريخ ميلادك',
                            value: _birthday,
                            onTap: _pickBirthday,
                            icon: Icons.calendar_month_outlined,
                          ),
                          const SizedBox(height: 24),
                          _selectField(label: 'الدولة', hint: 'اختر دولتك', value: _country, onTap: _pickCountry),
                          const SizedBox(height: 48),
                          Center(
                            child: SizedBox(
                              width: 220,
                              height: 50,
                              child: FilledButton(
                                style: FilledButton.styleFrom(
                                  backgroundColor: HL.primary,
                                  foregroundColor: HL.onPrimary,
                                  shape: const StadiumBorder(),
                                ),
                                onPressed: _saving || _uploading ? null : _submit,
                                child: _saving
                                    ? SizedBox(
                                        width: 22,
                                        height: 22,
                                        child: CircularProgressIndicator(strokeWidth: 2.2, color: HL.onPrimary),
                                      )
                                    : const Text('تأكيد', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _photo() => Semantics(
        label: 'تغيير الصورة الشخصية',
        button: true,
        child: GestureDetector(
          onTap: _uploading ? null : _choosePhoto,
          child: Container(
            width: 110,
            height: 110,
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: HL.card,
              border: Border.all(color: HL.border),
            ),
            child: Stack(
              fit: StackFit.expand,
              children: [
                if (_avatarUrl.isNotEmpty)
                  HappyNetworkImage(_avatarUrl, fit: BoxFit.cover)
                else
                  Icon(Icons.add_a_photo_outlined, color: HL.primary, size: 32),
                if (_uploading)
                  ColoredBox(
                    color: const Color(0x88000000),
                    child: Center(child: CircularProgressIndicator(strokeWidth: 2, color: HL.primary)),
                  ),
              ],
            ),
          ),
        ),
      );
}
