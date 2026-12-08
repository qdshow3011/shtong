import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/features/form/form.dart';
import 'package:shtong/l10n/l10n.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'models.dart';
import 'state.dart';

class XboardTicketsView extends ConsumerStatefulWidget {
  const XboardTicketsView({super.key});

  @override
  ConsumerState<XboardTicketsView> createState() => _XboardTicketsViewState();
}

class _XboardTicketsViewState extends ConsumerState<XboardTicketsView> {
  @override
  void initState() {
    super.initState();
    unawaited(
      ref
          .read(xboardProvider.notifier)
          .refreshTickets()
          .catchError((Object _) {}),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final appLocalizations = context.appLocalizations;
    return Scaffold(
      title: appLocalizations.xboardTickets,
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.add,
          tooltip: appLocalizations.xboardTicketNew,
          onPressed: () {
            BaseNavigator.push(context, const XboardNewTicketView());
          },
        ),
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: appLocalizations.xboardRefresh,
          isLoading: state.busy,
          onPressed: () {
            unawaited(
              globalState.safeRun(
                () => ref.read(xboardProvider.notifier).refreshTickets(),
                silence: false,
                title: appLocalizations.xboardTickets,
              ),
            );
          },
        ),
      ],
      body: NullStatusSwitcher(
        isLoading: state.tickets.isEmpty && state.busy,
        child: ListView(
          padding: context.listInsets.page().copyWith(
                top: context.sectionsTopPadding,
                bottom: 20 + context.bottomInset,
              ),
          children: [
            generateSection(
              items: [
                if (state.tickets.isEmpty && !state.busy)
                  DecorationListItem(
                    title: Text(appLocalizations.xboardTicketEmpty),
                  ),
                for (final ticket in state.tickets)
                  DecorationListItem(
                    leading: GlyphIcon(
                      ticket.status == 0
                          ? AppGlyphs.send
                          : AppGlyphs.checkCircle,
                    ),
                    title: Text(ticket.subject),
                    subtitle: Text(
                      [
                        ticket.status == 0
                            ? appLocalizations.xboardTicketOpen
                            : appLocalizations.xboardTicketClosed,
                        DateTime.fromMillisecondsSinceEpoch(
                          ticket.createdAt * 1000,
                        ).show,
                      ].join(' · '),
                    ),
                    onPressed: () {
                      BaseNavigator.push(
                        context,
                        XboardTicketDetailView(ticket: ticket),
                      );
                    },
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class XboardTicketDetailView extends ConsumerStatefulWidget {
  const XboardTicketDetailView({super.key, required this.ticket});

  final XboardTicket ticket;

  @override
  ConsumerState<XboardTicketDetailView> createState() =>
      _XboardTicketDetailViewState();
}

class _XboardTicketDetailViewState
    extends ConsumerState<XboardTicketDetailView> {
  late final TextEditingController _replyController;
  var _saving = false;

  @override
  void initState() {
    super.initState();
    _replyController = TextEditingController();
    unawaited(
      ref
          .read(xboardProvider.notifier)
          .refreshTicketDetail(widget.ticket.id)
          .catchError((Object _) {}),
    );
  }

  @override
  void dispose() {
    _replyController.dispose();
    super.dispose();
  }

  Future<void> _reply() async {
    final message = _replyController.text.trim();
    if (message.isEmpty) return;
    setState(() => _saving = true);
    try {
      await ref
          .read(xboardProvider.notifier)
          .replyTicket(widget.ticket.id, message);
      _replyController.clear();
    } catch (e) {
      if (mounted) {
        await dialogs.showAlert(
          title: context.appLocalizations.tip,
          message: TextSpan(
            text: userFacingErrorMessage(e, context.appLocalizations),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appLocalizations = context.appLocalizations;
    final state = ref.watch(xboardProvider);
    final ticket = state.tickets.firstWhere(
      (item) => item.id == widget.ticket.id,
      orElse: () => widget.ticket,
    );
    return Scaffold(
      title: ticket.subject,
      isLoading: _saving,
      body: ListView(
        padding: context.listInsets.page().copyWith(
              top: context.sectionsTopPadding,
              bottom: 20 + context.bottomInset,
            ),
        children: [
          generateSection(
            items: [
              for (final message in ticket.messages)
                DecorationListItem(
                  leading: GlyphIcon(
                    message.isMe ? AppGlyphs.account : AppGlyphs.send,
                  ),
                  title: Text(
                    message.isMe
                        ? appLocalizations.xboardYou
                        : appLocalizations.xboardAdmin,
                  ),
                  subtitle: Text(message.message),
                ),
              if (ticket.status == 0) ...[
                FormRow(
                  title: appLocalizations.xboardTicketReply,
                  trailing: FormRowTextField(
                    controller: _replyController,
                    hintText: appLocalizations.xboardTicketMessage,
                    keyboardType: TextInputType.multiline,
                    textInputAction: TextInputAction.send,
                    onFieldSubmitted: (_) => _reply(),
                  ),
                ),
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.send),
                  title: Text(appLocalizations.xboardSend),
                  onPressed: _saving ? null : _reply,
                ),
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.close),
                  title: Text(appLocalizations.xboardTicketClose),
                  onPressed: () {
                    unawaited(
                      globalState.safeRun(
                        () => ref
                            .read(xboardProvider.notifier)
                            .closeTicket(ticket.id),
                        silence: false,
                        title: appLocalizations.xboardTicketClose,
                      ),
                    );
                  },
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

class XboardNewTicketView extends ConsumerStatefulWidget {
  const XboardNewTicketView({super.key});

  @override
  ConsumerState<XboardNewTicketView> createState() =>
      _XboardNewTicketViewState();
}

class _XboardNewTicketViewState extends ConsumerState<XboardNewTicketView> {
  late final TextEditingController _subjectController;
  late final TextEditingController _messageController;
  var _level = 1;
  var _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _subjectController = TextEditingController();
    _messageController = TextEditingController();
  }

  @override
  void dispose() {
    _subjectController.dispose();
    _messageController.dispose();
    super.dispose();
  }

  String _levelLabel(int level, AppLocalizations l10n) {
    return switch (level) {
      0 => l10n.xboardTicketLevelLow,
      2 => l10n.xboardTicketLevelHigh,
      _ => l10n.xboardTicketLevelMedium,
    };
  }

  Future<void> _submit() async {
    final appLocalizations = context.appLocalizations;
    if (_subjectController.text.trim().isEmpty ||
        _messageController.text.trim().isEmpty) {
      setState(() => _error = appLocalizations.required);
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await ref.read(xboardProvider.notifier).saveTicket(
            _subjectController.text.trim(),
            _level,
            _messageController.text.trim(),
          );
      if (mounted) Navigator.of(context).pop();
    } catch (e) {
      if (mounted) {
        setState(
          () => _error = userFacingErrorMessage(e, context.appLocalizations),
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appLocalizations = context.appLocalizations;
    return FormPage(
      title: appLocalizations.xboardTicketNew,
      onSave: _submit,
      saving: _saving,
      error: _error,
      children: [
        generateSection(
          items: [
            FormRow(
              title: appLocalizations.xboardTicketSubject,
              trailing: FormRowTextField(
                controller: _subjectController,
                hintText: appLocalizations.required,
                textInputAction: TextInputAction.next,
              ),
            ),
            ListItem<int>.options(
              leading: const GlyphIcon(AppGlyphs.info),
              title: Text(appLocalizations.xboardLevel),
              options: const [0, 1, 2],
              value: _level,
              textBuilder: (level) => _levelLabel(level, appLocalizations),
              onChanged: (level) {
                if (level != null) setState(() => _level = level);
              },
            ),
            FormRow(
              title: appLocalizations.xboardTicketMessage,
              trailing: FormRowTextField(
                controller: _messageController,
                hintText: appLocalizations.required,
                keyboardType: TextInputType.multiline,
                textInputAction: TextInputAction.done,
                onFieldSubmitted: (_) => _submit(),
              ),
            ),
          ],
        ),
      ],
    );
  }
}
