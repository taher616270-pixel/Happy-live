import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/user_model.dart';
import 'package:general/src/features/profile/social/presentation/f_f_f_v/view/page/f_f_f_screen.dart';
import 'package:general/src/features/profile/social/social_end_points.dart';
import 'package:general/src/features/profile/social/social_strings.dart';

/// One page of the people a person follows, as a visitor of his page may read them (the server answers `relations?type=1&user_id=`; his
/// followers, his friends and his visitors are his alone and the server refuses them).
typedef OthersFollowingPage = Future<({List<UserModel> people, int? lastPage})> Function(String userId, int page);

Future<({List<UserModel> people, int? lastPage})> loadOthersFollowingPage(String userId, int page) async {
  final response = await di<DioFactory>().get(
    '${SocialEndPoints.relations}?type=1&user_id=$userId&page=$page',
  );
  final parsed = BaseResponse<List<UserModel>>.fromJson(
    response.data,
    fromJsonT: (json) => (json as List).map((e) => UserModel.fromJson(e)).toList(),
  );
  return (people: parsed.data ?? const <UserModel>[], lastPage: parsed.paginates?.lastPage);
}

/// The people [userId] follows: the one list of another person a visitor can open.
class OthersFollowingScreen extends StatefulWidget {
  final String userId;
  final OthersFollowingPage load;

  const OthersFollowingScreen({super.key, required this.userId, this.load = loadOthersFollowingPage});

  @override
  State<OthersFollowingScreen> createState() => _OthersFollowingScreenState();
}

class _OthersFollowingScreenState extends State<OthersFollowingScreen> {
  final List<UserModel> _people = [];
  final ScrollController _scroll = ScrollController();
  int _page = 0;
  int? _lastPage;
  bool _loading = false;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.pixels >= _scroll.position.maxScrollExtent - 200) _more();
    });
    _more();
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _more() async {
    if (_loading || (_lastPage != null && _page >= _lastPage!)) return;
    setState(() => _loading = true);
    try {
      final next = await widget.load(widget.userId, _page + 1);
      if (!mounted) return;
      setState(() {
        _page += 1;
        _lastPage = next.lastPage ?? (next.people.isEmpty ? _page : null);
        _people.addAll(next.people);
        _failed = false;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _failed = true;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(SocialStrings.theirFollowing.tr())),
      body: _people.isEmpty
          ? Center(
              child: _loading
                  ? const AppLoading.inline()
                  : Text(
                      (_failed ? StringManager.somethingWrong : SocialStrings.titleFollowing).tr(),
                      textAlign: TextAlign.center,
                    ),
            )
          : ListView.builder(
              controller: _scroll,
              itemCount: _people.length,
              itemBuilder: (_, i) => FFFVUserInfoRow(user: _people[i]),
            ),
    );
  }
}
