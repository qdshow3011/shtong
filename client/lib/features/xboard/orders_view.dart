import 'dart:async';

import 'package:shtong/common/common.dart';
import 'package:shtong/state.dart';
import 'package:shtong/ui/icons/icons.dart';
import 'package:shtong/ui/ui.dart';
import 'package:shtong/widgets/widgets.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import 'models.dart';
import 'plans_view.dart';
import 'state.dart';

class XboardOrdersView extends ConsumerStatefulWidget {
  const XboardOrdersView({super.key});

  @override
  ConsumerState<XboardOrdersView> createState() => _XboardOrdersViewState();
}

class _XboardOrdersViewState extends ConsumerState<XboardOrdersView> {
  @override
  void initState() {
    super.initState();
    unawaited(
      ref
          .read(xboardProvider.notifier)
          .refreshOrders()
          .catchError((Object _) {}),
    );
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(xboardProvider);
    final appLocalizations = context.appLocalizations;
    return Scaffold(
      title: appLocalizations.xboardOrders,
      iconActions: [
        IconButtonData(
          glyph: AppGlyphs.refresh,
          tooltip: appLocalizations.xboardRefresh,
          isLoading: state.busy,
          onPressed: () {
            unawaited(
              globalState.safeRun(
                () => ref.read(xboardProvider.notifier).refreshOrders(),
                silence: false,
                title: appLocalizations.xboardOrders,
              ),
            );
          },
        ),
      ],
      body: NullStatusSwitcher(
        isLoading: state.orders.isEmpty && state.busy,
        child: ListView(
          padding: context.listInsets.page().copyWith(
            top: context.sectionsTopPadding,
            bottom: 20 + context.bottomInset,
          ),
          children: [
            generateSection(
              items: [
                for (final order in state.orders)
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.exchanges),
                    title: Text(order.plan?.name ?? order.tradeNo),
                    subtitle: Text(
                      [
                        order.tradeNo,
                        formatCents(order.totalAmount),
                        DateTime.fromMillisecondsSinceEpoch(
                          order.createdAt * 1000,
                        ).show,
                      ].join(' · '),
                    ),
                    trailing: Text(
                      xboardOrderStatusLabel(order.status, appLocalizations),
                    ),
                    onPressed: () {
                      BaseNavigator.push(
                        context,
                        XboardOrderDetailView(order: order),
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

class XboardOrderDetailView extends ConsumerStatefulWidget {
  const XboardOrderDetailView({super.key, required this.order});

  final XboardOrder order;

  @override
  ConsumerState<XboardOrderDetailView> createState() =>
      _XboardOrderDetailViewState();
}

class _XboardOrderDetailViewState extends ConsumerState<XboardOrderDetailView> {
  var _busy = false;
  XboardCheckoutResult? _checkout;

  @override
  void initState() {
    super.initState();
    if (widget.order.status == 0) {
      unawaited(
        ref
            .read(xboardProvider.notifier)
            .refreshPaymentMethods()
            .catchError((Object _) {}),
      );
    }
  }

  Future<void> _payWith(XboardPaymentMethod method) async {
    setState(() => _busy = true);
    try {
      final result = await ref
          .read(xboardProvider.notifier)
          .checkout(widget.order.tradeNo, method.id);
      if (!mounted) return;
      setState(() => _checkout = result);
      final url = result.paymentUrl;
      if (url != null) {
        await launchUrl(
          Uri.parse(url),
          mode: LaunchMode.externalApplication,
        );
      }
      await ref.read(xboardProvider.notifier).refreshOrders();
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
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _poll() async {
    setState(() => _busy = true);
    try {
      final status = await ref
          .read(xboardProvider.notifier)
          .checkOrder(widget.order.tradeNo);
      if (!mounted) return;
      dialogs.showBanner(
        xboardOrderStatusLabel(status, context.appLocalizations),
      );
      if (status != widget.order.status) {
        await ref.read(xboardProvider.notifier).refreshOrders();
      }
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
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appLocalizations = context.appLocalizations;
    final state = ref.watch(xboardProvider);
    final order = widget.order;
    final checkout = _checkout;
    return Scaffold(
      title: order.tradeNo,
      isLoading: _busy,
      body: ListView(
        padding: context.listInsets.page().copyWith(
          top: context.sectionsTopPadding,
          bottom: 20 + context.bottomInset,
        ),
        children: [
          generateSection(
            items: [
              DecorationListItem(
                title: Text(appLocalizations.xboardPlan),
                trailing: Text(order.plan?.name ?? '-'),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardPeriod),
                trailing: Text(
                  xboardPeriodLabel(order.period, appLocalizations),
                ),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardTotal),
                trailing: Text(formatCents(order.totalAmount)),
              ),
              if (order.handlingAmount > 0)
                DecorationListItem(
                  title: Text(appLocalizations.xboardHandlingFee),
                  trailing: Text(formatCents(order.handlingAmount)),
                ),
              DecorationListItem(
                title: Text(appLocalizations.xboardOrderStatus),
                trailing: Text(
                  xboardOrderStatusLabel(order.status, appLocalizations),
                ),
              ),
              DecorationListItem(
                title: Text(appLocalizations.xboardCreatedAt),
                trailing: Text(
                  DateTime.fromMillisecondsSinceEpoch(
                    order.createdAt * 1000,
                  ).show,
                ),
              ),
              DecorationListItem(
                leading: const GlyphIcon(AppGlyphs.refresh),
                title: Text(appLocalizations.xboardOrderCheck),
                onPressed: _poll,
              ),
              if (order.status == 0 && checkout == null)
                for (final method in state.paymentMethods)
                  DecorationListItem(
                    leading: const GlyphIcon(AppGlyphs.exchanges),
                    title: Text(
                      '${appLocalizations.xboardOrderPay} · ${method.name}',
                    ),
                    onPressed: _busy ? null : () => _payWith(method),
                  ),
              if (checkout?.paymentCode != null &&
                  QrCodeView.fits(checkout!.paymentCode!))
                Center(child: QrCodeView(data: checkout.paymentCode!)),
              if (checkout?.paymentUrl != null)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.openExternal),
                  title: Text(appLocalizations.xboardOpenPayment),
                  subtitle: Text(checkout!.paymentUrl!),
                  onPressed: () {
                    unawaited(
                      launchUrl(
                        Uri.parse(checkout.paymentUrl!),
                        mode: LaunchMode.externalApplication,
                      ),
                    );
                  },
                ),
              if (order.status == 0)
                DecorationListItem(
                  leading: const GlyphIcon(AppGlyphs.close),
                  title: Text(appLocalizations.xboardOrderCancel),
                  onPressed: () {
                    unawaited(
                      globalState.safeRun(
                        () => ref
                            .read(xboardProvider.notifier)
                            .cancelOrder(order.tradeNo),
                        silence: false,
                        title: appLocalizations.xboardOrderCancel,
                      ),
                    );
                  },
                ),
            ],
          ),
        ],
      ),
    );
  }
}
