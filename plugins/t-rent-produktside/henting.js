/* Setningen om henting kvelden før skal alltid starte på ny linje. */
(function () {
	var BLOKK = /^(P|DIV|H[1-6]|UL|OL|LI)$/;
	var SETNING = /Henting kvelden før|Mulighet at hente kvelden før|Collection the evening before/;

	/* true: noden slutter med linjeskift. false: slutter med tekst. null: tom. */
	function slutterMedSkift(node) {
		if (node.nodeType === 3) return node.data.trim() === '' ? null : false;
		if (node.nodeName === 'BR' || BLOKK.test(node.nodeName)) return true;
		for (var i = node.childNodes.length - 1; i >= 0; i--) {
			var svar = slutterMedSkift(node.childNodes[i]);
			if (svar !== null) return svar;
		}
		return null;
	}

	function trengerSkift(node, rot) {
		while (node !== rot && !BLOKK.test(node.nodeName)) {
			for (var forrige = node.previousSibling; forrige; forrige = forrige.previousSibling) {
				var svar = slutterMedSkift(forrige);
				if (svar !== null) return !svar;
			}
			node = node.parentNode;
		}
		return false;
	}

	document.querySelectorAll('.woocommerce-product-details__short-description').forEach(function (rot) {
		var gang = document.createTreeWalker(rot, NodeFilter.SHOW_TEXT);
		var noder = [];
		while (gang.nextNode()) noder.push(gang.currentNode);
		noder.forEach(function (tekst) {
			/* Vanlig bindestrek i klokkeslettene. */
			if (tekst.data.indexOf('–') !== -1) tekst.data = tekst.data.replace(/–/g, '-');
			var treff = tekst.data.match(SETNING);
			if (!treff) return;
			var del = treff.index > 0 ? tekst.splitText(treff.index) : tekst;
			if (trengerSkift(del, rot)) del.parentNode.insertBefore(document.createElement('br'), del);
		});
	});
})();
