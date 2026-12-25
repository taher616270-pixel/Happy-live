import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/data/room_report_remote.dart';
import 'package:general/src/features/room/room_strings.dart';

/// The one call a report makes; the sheet's default is [sendRoomReport].
typedef RoomReportSender = Future<String> Function({
  required String userId,
  required String roomId,
  required String kind,
  required String details,
  String? imagePath,
});

/// The report a person files in a room about another person: the kind, the words, and a picture when wanted.
/// The kinds are sent as keys; the words next to them come from the language files.
class RoomReportSheet extends StatefulWidget {
  const RoomReportSheet({required this.userId, required this.roomId, this.send = sendRoomReport, super.key});

  final String userId;
  final String roomId;
  final RoomReportSender send;

  /// Opens the sheet over the current screen.
  static Future<void> show(String userId, String roomId, {RoomReportSender send = sendRoomReport}) async {
    final ctx = navKey.currentContext;
    if (ctx == null) return;
    await showAppBottomSheet<void>(
      ctx,
      title: StringManager.report.tr(),
      child: RoomReportSheet(userId: userId, roomId: roomId, send: send),
    );
  }

  @override
  State<RoomReportSheet> createState() => _RoomReportSheetState();
}

class _RoomReportSheetState extends State<RoomReportSheet> {
  static const int _minLength = 10;
  static const int _maxLength = 1000;

  static const List<(String, String)> _kinds = [
    ('functional_problem', RoomStrings.reportFunctionProblem),
    ('suggestion', RoomStrings.reportSuggestion),
    ('recharge', RoomStrings.reportRecharge),
    ('other', StringManager.other),
  ];

  final TextEditingController _details = TextEditingController();
  final ImagePicker _picker = ImagePicker();
  String _kind = _kinds.first.$1;
  String? _imagePath;
  bool _sending = false;

  @override
  void dispose() {
    _details.dispose();
    super.dispose();
  }

  Future<void> _pickImage() async {
    final picked = await Methods.pickImageSafely(_picker, source: ImageSource.gallery);
    if (picked == null) return;
    if (picked.path.toLowerCase().endsWith('.gif')) {
      Methods().showWarningGifDialog();
      return;
    }
    final megabytes = await File(picked.path).length() / (1024 * 1024);
    if (megabytes > 2) {
      if (mounted) AppToast.error(context, StringManager.picSize.tr());
      return;
    }
    final compressed = await Methods().compressFile(xFile: picked);
    if (mounted) setState(() => _imagePath = compressed.path);
  }

  Future<void> _send() async {
    if (_details.text.trim().length < _minLength) {
      AppToast.error(context, StringManager.yourDescriptionLessThan.tr());
      return;
    }
    setState(() => _sending = true);
    try {
      final message = await widget.send(
        userId: widget.userId,
        roomId: widget.roomId,
        kind: _kind,
        details: _details.text.trim(),
        imagePath: _imagePath,
      );
      if (!mounted) return;
      AppToast.success(context, message);
      Navigator.pop(context);
    } catch (error) {
      if (!mounted) return;
      setState(() => _sending = false);
      AppToast.error(context, NetworkExceptions.getErrorMessage(error is NetworkExceptions ? error : NetworkExceptions.getDioException(error)));
    }
  }

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final kind in _kinds)
            AppRadioRow(
              label: kind.$2.tr(),
              selected: _kind == kind.$1,
              onTap: _sending ? null : () => setState(() => _kind = kind.$1),
            ),
          SizedBox(height: AppSpace.md.h),
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
            child: AppTextField(
              controller: _details,
              label: StringManager.description.tr(),
              hint: StringManager.feedbackDescription.tr(),
              maxLines: 6,
              maxLength: _maxLength,
              enabled: !_sending,
            ),
          ),
          SizedBox(height: AppSpace.md.h),
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
            child: Text(
              StringManager.screenshot.tr(),
              style: AppText.title(context),
            ),
          ),
          SizedBox(height: AppSpace.sm.h),
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
            child: InkWell(
              onTap: _sending ? null : _pickImage,
              child: AppDashedBox(
                width: 80.w,
                height: 80.h,
                child: _imagePath == null
                    ? Icon(Icons.add_photo_alternate_outlined, color: AppRole.textSecondary, size: AppSize.icon.w)
                    : ClipRRect(
                        borderRadius: BorderRadius.circular(AppRadius.sm.r),
                        child: Image.file(File(_imagePath!), fit: BoxFit.cover),
                      ),
              ),
            ),
          ),
          SizedBox(height: AppSpace.lg.h),
          Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
            child: AppButton(label: StringManager.report, onPressed: _sending ? null : _send, isLoading: _sending),
          ),
          SizedBox(height: AppSpace.lg.h),
        ],
      ),
    );
  }
}
