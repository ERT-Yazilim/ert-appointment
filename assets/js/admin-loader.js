(function () {
	var moduleUrl = window.ertaAdminModuleUrl;

	if (!moduleUrl || typeof moduleUrl !== 'string') {
		console.error('[ERTA] Missing admin module URL.');
		return;
	}

	import(moduleUrl).catch(function (error) {
		console.error('[ERTA] Failed to load admin module:', error);
	});
})();
