import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/data/live_report_api.dart';
import 'package:general/src/features/live/live_strings.dart';

/// The kinds a report can be, in the order the dialog lists them: the key goes to the server, the text is shown.
const List<(String, String)> liveReportTypes = [
  ('functional_problem', LiveStrings.reportFunctionalProblem),
  ('suggestion', LiveStrings.reportSuggestion),
  ('recharge', LiveStrings.reportRecharge),
  ('other', LiveStrings.reportOther),
];

const int liveReportMinLength = 10;

/// Reports a person met inside a broadcast: the kind, the words and an optional picture.
Future<void> showLiveReportUser(BuildContext context, {required String userId}) {
  return showAppBottomSheet<void>(
    context,
    title: LiveStrings.reportTitle.tr(),
    child: LiveReportUserForm(userId: userId),
  );
}

class LiveReportUserForm extends StatefulWidget {
  const LiveReportUserForm({super.key, required this.userId, this.api});

  final String userId;

  /// Tests give their own; the app uses the one the live feature registered.
  final LiveReportApi? api;

  @override
  State<LiveReportUserForm> createState() => _LiveReportUserFormState();
}

class _LiveReportUserFormState extends State<LiveReportUserForm> {
  final _details = TextEditingController();
  final _picker = ImagePicker();
  String _type = liveReportTypes.first.$1;
  String? _imagePath;
  bool _sending = false;

  @override
  void dispose() {
    _details.dispose();
    super.dispose();
  }

  Future<void> _pickImage() async {
    final picked = await Methods.pickImageSafely(_picker, source: ImageSource.gallery);
    if (picked == null || !mounted) return;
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
    final text = _details.text.trim();
    if (text.isEmpty) {
      AppToast.error(context, LiveStrings.reportEnterDetails.tr());
      return;
    }
    if (text.length < liveReportMinLength) {
      AppToast.error(context, LiveStrings.reportTooShort.tr());
      return;
    }
    setState(() => _sending = true);
    final api = widget.api ?? di<LiveReportApi>();
    final path = _imagePath;
    final result = await api.report(
      userId: widget.userId,
      type: _type,
      details: text,
      image: path == null ? null : File(path),
    );
    if (!mounted) return;
    setState(() => _sending = false);
    result.fold(
      (failure) => AppToast.error(context, NetworkExceptions.getErrorMessage(failure)),
      (message) {
        AppToast.success(context, message);
        Navigator.pop(context);
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final picture = _imagePath;
    return SingleChildScrollView(
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final (key, text) in liveReportTypes)
            AppRadioRow(label: text.tr(), selected: _type == key, onTap: () => setState(() => _type = key)),
          SizedBox(height: AppSpace.lg.h),
          AppTextField(
            controller: _details,
            label: LiveStrings.reportDescription.tr(),
            hint: LiveStrings.reportHint.tr(),
            maxLines: 6,
            maxLength: 2000,
            keyboardType: TextInputType.multiline,
          ),
          SizedBox(height: AppSpace.lg.h),
          TextWidget(LiveStrings.reportScreenshot.tr(), style: context.bodyMedium.bold),
          SizedBox(height: AppSpace.sm.h),
          InkWell(
            onTap: _pickImage,
            child: AppDashedBox(
              width: AppSize.avatarLg.w,
              height: AppSize.avatarLg.h,
              child: picture == null
                  ? Icon(Icons.add_photo_alternate_outlined, color: AppRole.textSecondary, size: AppSize.icon.w)
                  : ClipRRect(
                      borderRadius: BorderRadius.circular(AppRadius.sm),
                      child: Image.file(File(picture), width: AppSize.avatarLg.w, height: AppSize.avatarLg.h, fit: BoxFit.cover),
                    ),
            ),
          ),
          SizedBox(height: AppSpace.xl.h),
          AppButton(label: LiveStrings.reportSend.tr(), isLoading: _sending, onPressed: _sending ? null : _send),
        ],
      ),
    );
  }
}
