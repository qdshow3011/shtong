//go:build ios

package mobile

import "core"

// StartTunFd starts the TUN on the utun descriptor the PacketTunnel provider
// hands over, without a TunHandler: iOS has no protect equivalent to call
// back into, and the extension cannot resolve a connection's owner. The
// extension's own sockets are expected to bypass the tunnel by default,
// which is unverified on device.
func StartTunFd(fd int32, stack, address, dns, options string) bool {
	return core.StartTun(nil, int(fd), stack, address, dns, options)
}
