/* Page de configuration du plugin repas : commandes + plan diététique */

function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs"><span class="cmdAttr" data-l1key="id"></span></td>'
  tr += '<td><input class="cmdAttr form-control input-sm" data-l1key="name" placeholder="{{Nom}}"></td>'
  tr += '<td><span class="cmdAttr" data-l1key="type"></span> / <span class="cmdAttr" data-l1key="subType"></span></td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized"/>{{Historiser}}</label>'
  tr += '</td>'
  tr += '<td><span class="cmdAttr" data-l1key="htmlstate"></span></td>'
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td></tr>'
  $('#table_cmd tbody').append(tr)
  var row = $('#table_cmd tbody tr').last()
  row.setValues(_cmd, '.cmdAttr')
}

var repasConf = {
  url: 'plugins/repas/core/ajax/repas.ajax.php',

  alert: function (msg, level) {
    if (window.jeedomUtils && jeedomUtils.showAlert) {
      jeedomUtils.showAlert({ message: msg, level: level || 'danger' })
    } else {
      $('#div_alert').showAlert({ message: msg, level: level || 'danger' })
    }
  },

  call: function (action, params, cb) {
    $.ajax({
      type: 'POST',
      url: repasConf.url,
      data: $.extend({ action: action }, params || {}),
      dataType: 'json',
      global: false,
      error: function () { repasConf.alert('{{Erreur de communication avec Jeedom}}') },
      success: function (data) {
        if (data.state != 'ok') {
          repasConf.alert(data.result)
          return
        }
        if (cb) cb(data.result)
      }
    })
  },

  get: function (obj, path) {
    return path.split('.').reduce(function (o, k) { return (o && o[k] !== undefined) ? o[k] : '' }, obj)
  },

  set: function (obj, path, val) {
    var keys = path.split('.')
    var o = obj
    for (var i = 0; i < keys.length - 1; i++) {
      if (typeof o[keys[i]] !== 'object' || o[keys[i]] === null) o[keys[i]] = {}
      o = o[keys[i]]
    }
    o[keys[keys.length - 1]] = val
  },

  plan: {},

  fill: function (plan) {
    repasConf.plan = plan
    $('#form_repasPlan .planAttr').each(function () {
      $(this).val(repasConf.get(plan, $(this).attr('data-path')))
    })
  },

  load: function () {
    repasConf.call('getPlan', {}, repasConf.fill)
  },

  save: function () {
    var plan = JSON.parse(JSON.stringify(repasConf.plan || {}))
    $('#form_repasPlan .planAttr').each(function () {
      var v = $(this).val()
      if ($(this).attr('type') === 'number') v = parseFloat(String(v || '0').replace(',', '.'))
      repasConf.set(plan, $(this).attr('data-path'), v)
    })
    repasConf.call('savePlan', { plan: JSON.stringify(plan) }, function () {
      repasConf.plan = plan
      repasConf.alert('{{Plan sauvegardé}}', 'success')
    })
  }
}

$('#bt_repasSavePlan').off('click').on('click', function () { repasConf.save() })
$('#bt_repasResetPlan').off('click').on('click', function () {
  var go = function () { repasConf.call('resetPlan', {}, repasConf.fill) }
  var msg = '{{Remettre le plan d\'origine (suivi du 05/11/2026) ? Tes modifications seront perdues.}}'
  if (window.jeeDialog && jeeDialog.confirm) {
    jeeDialog.confirm(msg, function (ok) { if (ok) go() })
  } else if (window.bootbox) {
    bootbox.confirm(msg, function (ok) { if (ok) go() })
  } else if (confirm(msg)) {
    go()
  }
})
$('#bt_repasPanel').off('click').on('click', function () {
  window.location.href = 'index.php?v=d&m=repas&p=panel'
})

repasConf.load()
