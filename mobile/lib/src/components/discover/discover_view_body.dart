import 'package:general/src/core/index.dart';
import 'package:general/src/components/discover/discover_sections.dart';
import 'package:general/src/components/discover/home_discover_sections.dart';

class DiscoverViewBody extends StatefulWidget {
  const DiscoverViewBody({super.key});

  @override
  State<DiscoverViewBody> createState() => _DiscoverViewBodyState();
}

class _DiscoverViewBodyState extends State<DiscoverViewBody>
    with AutomaticKeepAliveClientMixin {
  final ScrollController _scroll = ScrollController();

  @override
  bool get wantKeepAlive => true;

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  @override
  void initState() {
    // Fire the sections' fetch explicitly: their own listeners never fire
    // because /my-data is already loaded before this widget builds.
    DiscoverSections.load();
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context); // Required for AutomaticKeepAliveClientMixin
    return RefreshIndicatorWidget(
      onRefresh: () async {
        DiscoverSections.refresh();
      },
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        controller: _scroll,
        slivers: [
          ...DiscoverSections.slivers(HomeDiscoverStyle(
            horizontalPadding: 10,
            title: (context, text) => TextWidget(
              text,
              style: context.bodyMedium.bold.size(15),
            ),
          )),
        ],
      ),
    );
  }
}
