/**
 * MP Calculadora de Cuotas — panel de administración.
 * Agregar/quitar métodos de pago y cuotas, activar o desactivar la integración y probar la conexión.
 */
jQuery(function ($) {
	'use strict';

	var $form = $('.liser-mpim-admin-form');
	var $list = $('#liser-mpim-methods-list');

	$('.liser-mpim-color').wpColorPicker();

	/* ---------- Pestañas ---------- */
	var $tabs = $('.liser-mpim-tabs .nav-tab');
	var $panels = $('.liser-mpim-panel');

	function showTab(id) {
		if (!$panels.filter('[data-panel="' + id + '"]').length) {
			id = $tabs.first().attr('data-tab');
		}
		$form.addClass('has-tabs');
		$tabs.each(function () {
			var on = $(this).attr('data-tab') === id;
			$(this).toggleClass('nav-tab-active', on).attr('aria-current', on ? 'page' : null);
		});
		$panels.each(function () {
			$(this).toggleClass('is-active', $(this).attr('data-panel') === id);
		});
		try { window.sessionStorage.setItem('liserMpimTab', id); } catch (e) { /* sin almacenamiento */ }
	}

	$tabs.on('click', function (e) {
		e.preventDefault();
		showTab($(this).attr('data-tab'));
	});

	// Si el navegador marca un campo inválido dentro de una pestaña oculta, se muestra esa pestaña.
	if ($form[0]) {
		$form[0].addEventListener('invalid', function (e) {
			var $p = $(e.target).closest('.liser-mpim-panel');
			if ($p.length && !$p.hasClass('is-active')) {
				showTab($p.attr('data-panel'));
			}
		}, true);
	}

	var startTab = (window.location.hash || '').replace('#liser-mpim-tab-', '');
	if (!startTab) {
		try { startTab = window.sessionStorage.getItem('liserMpimTab') || ''; } catch (e) { startTab = ''; }
	}
	showTab(startTab);

	function uid(prefix) {
		return prefix + Date.now().toString(36) + Math.floor(Math.random() * 46656).toString(36);
	}

	/* ---------- Integración con Mercado Pago ---------- */
	$('#liser-mpim-mp-enabled').on('change', function () {
		$form.attr('data-mp', this.checked ? 'on' : 'off');
	});

	/* ---------- Canales de venta ---------- */
	$('#liser-mpim-channels-enabled').on('change', function () {
		$form.attr('data-ch', this.checked ? 'on' : 'off');
	});

	var $chList = $('#liser-mpim-channels-list');

	$('#liser-mpim-add-channel').on('click', function () {
		if ($chList.children('.liser-mpim-channel').length >= 6) {
			return;
		}
		var html = $('#liser-mpim-tpl-channel').html().replace(/__C__/g, uid('n'));
		var $c = $($.parseHTML($.trim(html))).filter('.liser-mpim-channel');
		$chList.append($c);
		$c.find('input[type="text"]').first().trigger('focus').trigger('select');
	});

	$chList.on('click', '.liser-mpim-remove-channel', function () {
		if ($chList.children('.liser-mpim-channel').length <= 1) {
			return;
		}
		if (window.confirm(window.liserMpimAdmin.confirmChannel)) {
			$(this).closest('.liser-mpim-channel').remove();
		}
	});

	$list.on('change', '.liser-mpim-scope', function () {
		var $box = $(this).closest('.liser-mpim-ch-scope');
		$box.attr('data-scope', this.value);
		if (this.value === 'some' && !$box.find('input[type="checkbox"]:checked').length) {
			$box.find('input[type="checkbox"]').first().prop('checked', true);
		}
	});

	/* ---------- Probar conexión ---------- */
	$('#liser-mpim-test-conn').on('click', function () {
		var $r = $('#liser-mpim-test-result').css('color', '').text('Probando...');
		$.post(window.ajaxurl, { action: 'liser_mpim_test_connection', _wpnonce: window.liserMpimAdmin.nonce })
			.done(function (res) {
				$r.css('color', res.success ? '#1a7f37' : '#b32d2e').text(res.data && res.data.message ? res.data.message : 'Sin respuesta');
			})
			.fail(function () {
				$r.css('color', '#b32d2e').text('Error de red.');
			});
	});

	/* ---------- Cuotas ---------- */
	function newRow(key) {
		var html = $('#liser-mpim-tpl-row').html().replace(/__M__/g, key).replace(/__R__/g, uid('r'));
		var tbody = document.createElement('tbody');
		tbody.innerHTML = $.trim(html);
		return tbody.firstElementChild;
	}

	function addRow($card) {
		var row = newRow($card.attr('data-key'));
		$card.find('.liser-mpim-rows tbody').append(row);
		return $(row);
	}

	$list.on('click', '.liser-mpim-add-row', function () {
		var $row = addRow($(this).closest('.liser-mpim-method'));
		$row.find('input').first().trigger('focus');
	});

	$list.on('click', '.liser-mpim-remove-row', function () {
		$(this).closest('tr').remove();
	});

	/* ---------- Tipo de pago, ajuste y nombre ---------- */
	$list.on('change', '.liser-mpim-mode', function () {
		var $card = $(this).closest('.liser-mpim-method');
		$card.attr('data-mode', this.value);
		if (this.value === 'installments' && !$card.find('.liser-mpim-rows tr').length) {
			addRow($card);
		}
	});

	$list.on('change', '.liser-mpim-adj-type', function () {
		$(this).closest('.liser-mpim-method').attr('data-adj', this.value);
	});

	$list.on('input', '.liser-mpim-name', function () {
		$(this).closest('.liser-mpim-method').find('.liser-mpim-method__title').text($.trim(this.value) || 'Método de pago');
	});

	/* ---------- Mostrar / ocultar y eliminar ---------- */
	$list.on('click', '.liser-mpim-collapse', function () {
		var $card = $(this).closest('.liser-mpim-method');
		var collapsed = $card.toggleClass('is-collapsed').hasClass('is-collapsed');
		$(this).attr('aria-expanded', collapsed ? 'false' : 'true').text(collapsed ? 'Editar' : 'Ocultar');
	});

	$list.on('click', '.liser-mpim-remove-method', function () {
		if (window.confirm(window.liserMpimAdmin.confirm)) {
			$(this).closest('.liser-mpim-method').remove();
		}
	});

	/* ---------- Agregar método ---------- */
	$('#liser-mpim-add-method').on('click', function () {
		var key = uid('n');
		var html = $('#liser-mpim-tpl-method').html().replace(/__M__/g, key);
		var $card = $($.parseHTML($.trim(html))).filter('.liser-mpim-method');
		$list.append($card);
		$card.find('.liser-mpim-name').trigger('focus').trigger('select');
		if (window.scrollTo && $card[0].scrollIntoView) {
			$card[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		}
	});
});
