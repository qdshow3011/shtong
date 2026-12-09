//go:build ios

package core

import "net"

func updateSystemDNS(addr []string) {}

func shouldBlockConnection() bool { return false } // no fd-pressure probe on iOS

func tunProtect(callbacks TunCallbacks) func(int) bool {
	if callbacks == nil {
		return func(int) bool { return true } // expected to bypass the tunnel; unverified
	}
	return callbacks.Protect
}

func resolveUid(callbacks TunCallbacks, protocol int, source, target net.Addr) int {
	return callbacks.ResolveUid(protocol, source.String(), target.String())
}
