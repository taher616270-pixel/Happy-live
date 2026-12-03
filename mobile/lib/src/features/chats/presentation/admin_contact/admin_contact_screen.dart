import 'package:general/src/features/chats/common/relative_time.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/data/admin_contact_settings.dart';
import 'package:general/src/features/chats/presentation/admin_contact/widgets/admin_message_card.dart';
import 'package:general/src/features/chats/data/admin_messages_feed.dart';

class AdminContactScreen extends StatefulWidget {
  const AdminContactScreen({super.key});

  @override
  State<AdminContactScreen> createState() => _AdminContactScreenState();
}

class _AdminContactScreenState extends State<AdminContactScreen> {
  final ScrollController _scroll = ScrollController();
  AdminMessagesFeed get _source => di<AdminMessagesFeed>();

  @override
  void initState() {
    super.initState();
    _source.load(showLoading: _source.snapshot.value.messages.isEmpty);
    _source.snapshot.addListener(_markRead);
    if (di.isRegistered<AdminContactSettings>()) {
      di<AdminContactSettings>().ensureLoaded();
    }
    _scroll.addListener(() {
      if (_scroll.position.pixels == _scroll.position.maxScrollExtent) {
        _source.loadMore();
      }
    });
    _markRead();
  }

  void _markRead() {
    if (_source.snapshot.value.unread > 0) _source.markRead();
  }

  @override
  void dispose() {
    _source.snapshot.removeListener(_markRead);
    _scroll.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final settings =
        di.isRegistered<AdminContactSettings>() ? di<AdminContactSettings>() : null;
    return ValueListenableBuilder<AdminContact>(
      valueListenable: settings?.contact ?? ValueNotifier(const AdminContact()),
      builder: (context, contact, _) => Scaffold(
        backgroundColor: ColorManager.scaffoldBgAlt,
        appBar: AppConversationHeader(
          title: contact.title,
          titleMark: AppMiniLabel(label: ChatStrings.officialTeam.tr()),
        ),
        body: ValueListenableBuilder<AdminMessagesSnapshot>(
          valueListenable: _source.snapshot,
          builder: (context, snap, _) {
            final lines = [for (final l in snap.messages) if (l.title != '') l];
            return AppAsyncView(
              reqState: snap.state,
              title: ChatStrings.noAlerts.tr(),
              subTitle: ChatStrings.emptyNotifications.tr(),
              onTap: () => _source.load(showLoading: false),
              child: ListView.builder(
                controller: _scroll,
                reverse: true,
                physics: const AlwaysScrollableScrollPhysics(),
                itemCount: lines.length,
                itemBuilder: (_, i) => AdminMessageCard(
                  title: lines[i].title,
                  content: lines[i].content,
                  created: ChatTime.label(lines[i].createdAt, format: 'yyyy-MM-dd hh:mm a'),
                  img: lines[i].img,
                  url: lines[i].url,
                  avatar: contact.image,
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}
