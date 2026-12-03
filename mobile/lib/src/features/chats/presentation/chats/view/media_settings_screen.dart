import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/common/media_auto_download_prefs.dart';

class MediaSettingsScreen extends StatefulWidget {
  const MediaSettingsScreen({super.key});

  @override
  State<MediaSettingsScreen> createState() => _MediaSettingsScreenState();
}

class _MediaSettingsScreenState extends State<MediaSettingsScreen> {
  bool _autoPhotos = true;
  bool _autoVideos = false;
  MediaNetworkPolicy _policy = MediaNetworkPolicy.always;
  bool _loaded = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    _autoPhotos = MediaAutoDownloadPrefs.isAutoDownloadEnabled(ChatMediaKind.photo);
    _autoVideos = MediaAutoDownloadPrefs.isAutoDownloadEnabled(ChatMediaKind.video);
    _policy = MediaAutoDownloadPrefs.networkPolicy();
    if (mounted) setState(() => _loaded = true);
  }

  Future<void> _setAuto(ChatMediaKind kind, bool v) async {
    setState(() => kind == ChatMediaKind.photo ? _autoPhotos = v : _autoVideos = v);
    await MediaAutoDownloadPrefs.setAutoDownloadEnabled(kind, v);
  }

  Future<void> _setPolicy(MediaNetworkPolicy p) async {
    setState(() => _policy = p);
    await MediaAutoDownloadPrefs.setNetworkPolicy(p);
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      backgroundColor: ColorManager.scaffoldBg,
      title: ChatStrings.mediaSettings.tr(),
      body: !_loaded
          ? const Center(child: AppLoading())
          : ListView(
              padding: context.paddingSymmetric(vertical: AppSpace.md),
              children: [
                _sectionHeader(ChatStrings.autoDownloadSection.tr()),
                _switchTile(
                  key: const ValueKey('auto_download_photos'),
                  title: ChatStrings.autoDownloadPhotos.tr(),
                  subtitle: _autoPhotos ? ChatStrings.autoDownloadPhotosOn.tr() : ChatStrings.mediaAutoDownloadOff.tr(),
                  value: _autoPhotos,
                  onChanged: (v) => _setAuto(ChatMediaKind.photo, v),
                ),
                _switchTile(
                  key: const ValueKey('auto_download_videos'),
                  title: ChatStrings.autoDownloadVideos.tr(),
                  subtitle: _autoVideos ? ChatStrings.autoDownloadVideosOn.tr() : ChatStrings.mediaAutoDownloadOff.tr(),
                  value: _autoVideos,
                  onChanged: (v) => _setAuto(ChatMediaKind.video, v),
                ),
                Padding(
                  padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.xs),
                  child: TextWidget(
                    ChatStrings.voiceAlwaysAuto.tr(),
                    isTranslate: false,
                    style: context.bodySmall.colorExt(ColorManager.textPrimary.withValues(alpha: 0.6)),
                  ),
                ),
                if (_autoPhotos || _autoVideos) ...[
                  AppSpace.lg.hBox,
                  _sectionHeader(ChatStrings.whenToAutoDownload.tr()),
                  _radioTile(
                    title: ChatStrings.alwaysAutoSave.tr(),
                    subtitle: ChatStrings.wifiAndCellular.tr(),
                    value: MediaNetworkPolicy.always,
                  ),
                  _radioTile(
                    title: ChatStrings.wifiOnly.tr(),
                    subtitle: ChatStrings.savesCellularData.tr(),
                    value: MediaNetworkPolicy.wifiOnly,
                  ),
                  _radioTile(
                    title: ChatStrings.cellularOnly.tr(),
                    subtitle: ChatStrings.usefulIfWifiLimited.tr(),
                    value: MediaNetworkPolicy.mobileOnly,
                  ),
                ],
              ],
            ),
    );
  }

  Widget _sectionHeader(String text) {
    return Padding(
      padding: context.paddingOnly(start: AppSpace.lg, end: AppSpace.lg, top: AppSpace.sm, bottom: AppSpace.xs),
      child: TextWidget(
        text,
        isTranslate: false,
        style: context.bodyMedium.w600.colorExt(ColorManager.textPrimary),
      ),
    );
  }

  Widget _switchTile({
    Key? key,
    required String title,
    required String subtitle,
    required bool value,
    required ValueChanged<bool> onChanged,
  }) {
    return Container(
      key: key,
      margin: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
      padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.xs),
      decoration: BoxDecoration(
        color: ColorManager.textPrimary.withValues(alpha: 0.05),
        borderRadius: AppRadius.md.radius,
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  title,
                  isTranslate: false,
                  style: context.bodyLarge.w500.colorExt(ColorManager.textPrimary),
                ),
                TextWidget(
                  subtitle,
                  isTranslate: false,
                  style: context.bodySmall.colorExt(ColorManager.textPrimary.withValues(alpha: 0.6)),
                ),
              ],
            ),
          ),
          AppSwitch(value: value, onChanged: onChanged),
        ],
      ),
    );
  }

  Widget _radioTile({
    required String title,
    required String subtitle,
    required MediaNetworkPolicy value,
  }) {
    final selected = _policy == value;
    return InkWell(
      onTap: () => _setPolicy(value),
      child: Container(
        margin: context.paddingSymmetric(horizontal: AppSpace.md, vertical: AppSpace.xs),
        padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.md),
        decoration: BoxDecoration(
          color: selected
              ? AppRole.accent.withValues(alpha: 0.10)
              : ColorManager.textPrimary.withValues(alpha: 0.04),
          borderRadius: AppRadius.md.radius,
          border: Border.all(
            color: selected
                ? AppRole.primaryEdge
                : ColorManager.transparent,
            width: 1,
          ),
        ),
        child: Row(
          children: [
            Icon(
              selected ? Icons.radio_button_checked : Icons.radio_button_off,
              color: selected
                  ? AppRole.accentText
                  : ColorManager.textPrimary.withValues(alpha: 0.6),
              size: 22.h,
            ),
            AppSpace.md.wBox,
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextWidget(
                    title,
                    isTranslate: false,
                    style: context.bodyLarge
                        .w500
                        .colorExt(ColorManager.textPrimary),
                  ),
                  TextWidget(
                    subtitle,
                    isTranslate: false,
                    style: context.bodySmall.colorExt(
                      ColorManager.textPrimary.withValues(alpha: 0.6),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
