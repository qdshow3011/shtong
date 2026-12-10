import 'package:shtong/common/common.dart';
import 'package:shtong/views/connection/requests.dart';
import 'package:shtong/views/profiles/profiles.dart';
import 'package:shtong/views/proxies/proxies.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';

class NodeConfigView extends StatefulWidget {
  const NodeConfigView({super.key});

  @override
  State<NodeConfigView> createState() => _NodeConfigViewState();
}

class _NodeConfigViewState extends State<NodeConfigView> {
  var _index = 0;
  final _visited = <int>{0};

  @override
  Widget build(BuildContext context) {
    final l10n = context.appLocalizations;
    final pages = <Widget>[
      const ProxiesView(),
      const RequestsView(),
      const ProfilesView(),
    ];
    return Scaffold(
      title: l10n.navNodeConfig,
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: EdgeInsets.fromLTRB(
              context.listInsets.margin,
              context.sectionsTopPadding,
              context.listInsets.margin,
              8,
            ),
            child: SegmentedControl<int>(
              size: TonalButtonSize.section,
              stretches: true,
              segments: [
                (0, l10n.xboardNodes),
                (1, l10n.requests),
                (2, l10n.profiles),
              ],
              value: _index,
              onChanged: (index) => setState(() {
                _index = index;
                _visited.add(index);
              }),
            ),
          ),
          Expanded(
            child: IndexedStack(
              index: _index,
              children: [
                for (final (index, page) in pages.indexed)
                  if (_visited.contains(index))
                    page
                  else
                    const SizedBox.shrink(),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
