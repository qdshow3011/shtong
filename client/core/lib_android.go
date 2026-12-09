//go:build android

package core

import (
	"core/platform"
	"net"

	"github.com/metacubex/mihomo/dns"
)

func updateSystemDNS(addr []string) {
	dns.UpdateSystemDNS(addr)
	dns.FlushCacheWithDefaultResolver()
}

func shouldBlockConnection() bool { return platform.ShouldBlockConnection() }

func tunProtect(callbacks TunCallbacks) func(int) bool {
	if callbacks == nil {
		return func(int) bool { return false }
	}
	return callbacks.Protect
}

func resolveUid(callbacks TunCallbacks, protocol int, source, target net.Addr) int {
	if sdkVersion.Load() < 29 {
		return platform.QuerySocketUidFromProcFs(source, target)
	}
	return callbacks.ResolveUid(protocol, source.String(), target.String())
}
