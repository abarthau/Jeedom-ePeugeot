<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect('admin')) {
  include_file('desktop', '404', 'php');
  die();
}
?>
<form class="form-horizontal" id="form_epeugeot">
  <fieldset>
    <legend><i class="fas fa-user-lock"></i> {{1. Compte Peugeot}} <span class="label label-default" id="ep_account">...</span></legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Pays du compte}}</label>
      <div class="col-md-2">
        <select class="configKey form-control" data-l1key="country" id="sel_epCountry">
          <?php
          foreach (epeugeot::countries() as $country) {
            echo '<option value="' . $country . '">' . $country . '</option>';
          }
          ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Se connecter}}</label>
      <div class="col-md-7">
        <ol style="padding-left:18px;">
          <li>{{Sur un ordinateur, ouvrez la page de connexion puis, dans cette page, appuyez sur F12 et choisissez l'onglet Réseau (Network). Cochez « Conserver le journal » (Preserve log) : sans cela, l'adresse est effacée à chaque changement de page.}}</li>
          <li>{{Connectez-vous avec le compte de l'application MyPeugeot, puis validez l'autorisation si elle est demandée. La page change une ou plusieurs fois, puis s'arrête : c'est normal.}}</li>
          <li>{{Dans le filtre de l'onglet Réseau, tapez oauth2redirect. Copiez l'adresse qui commence par mymap://oauth2redirect et collez-la ci-dessous sans attendre : elle expire vite.}}</li>
        </ol>
        <a class="btn btn-default" id="bt_epAuth"><i class="fas fa-external-link-alt"></i> {{Ouvrir la page de connexion Peugeot}}</a>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Adresse ou code obtenu}}</label>
      <div class="col-md-5">
        <input class="form-control" id="in_epCode" autocomplete="off" placeholder="mymap://oauth2redirect/fr?code=...">
      </div>
      <div class="col-md-3">
        <a class="btn btn-success" id="bt_epLogin"><i class="fas fa-check"></i> {{Valider}}</a>
        <a class="btn btn-danger" id="bt_epLogout"><i class="fas fa-sign-out-alt"></i> {{Déconnecter}}</a>
      </div>
    </div>

    <legend><i class="fas fa-satellite-dish"></i> {{2. Commandes à distance}} <span class="label label-default" id="ep_remote">...</span></legend>
    <div class="alert alert-info">{{Facultatif : la lecture des informations fonctionne sans cette étape. Le service E-Remote ou Connect Plus doit être actif sur le véhicule, et le code PIN déjà créé dans l'application MyPeugeot. Trop d'essais erronés bloquent le code PIN.}}</div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Code reçu par SMS}}</label>
      <div class="col-md-2">
        <input class="form-control" id="in_epSms" autocomplete="off">
      </div>
      <div class="col-md-3">
        <a class="btn btn-default" id="bt_epSms"><i class="fas fa-sms"></i> {{Recevoir le SMS}}</a>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Code PIN MyPeugeot}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Le code à 4 chiffres demandé par l'application pour les commandes à distance. Il est conservé chiffré par Jeedom, car il sert à chaque renouvellement d'accès.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input type="password" class="form-control" id="in_epPin" autocomplete="new-password" maxlength="8">
      </div>
      <div class="col-md-3">
        <a class="btn btn-success" id="bt_epActivate"><i class="fas fa-check"></i> {{Activer}}</a>
      </div>
    </div>

    <legend><i class="fas fa-cogs"></i> {{3. Réglages}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Intervalle de lecture (secondes)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{300 par défaut, 60 au minimum. En charge, en route ou en climatisation, la lecture passe à 120 secondes.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input type="number" min="60" max="3600" class="configKey form-control" data-l1key="poll" placeholder="300">
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Réveil pendant la charge (minutes)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Demande au véhicule des valeurs fraîches pendant la charge. 0 pour désactiver. Demande les commandes à distance.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input type="number" min="0" max="240" class="configKey form-control" data-l1key="wake" placeholder="15">
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Port interne du démon}}
        <sup><i class="fas fa-question-circle tooltips" title="{{À ne changer qu'en cas de conflit, puis redémarrer le démon.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input type="number" min="1024" max="65535" class="configKey form-control" data-l1key="socketport" placeholder="55137">
      </div>
    </div>
  </fieldset>
</form>
<script>
  (function() {
    function byId(_id) {
      return document.getElementById(_id)
    }

    function call(_data, _success) {
      $.ajax({
        type: 'POST',
        url: 'plugins/epeugeot/core/ajax/epeugeot.ajax.php',
        data: _data,
        dataType: 'json',
        error: function(request, status, error) {
          handleAjaxError(request, status, error)
        },
        success: function(data) {
          if (data.state != 'ok') {
            $.fn.showAlert({ message: data.result, level: 'danger' })
            return
          }
          _success(data.result)
        }
      })
    }

    function label(_id, _ok, _text) {
      byId(_id).className = 'label label-' + (_ok ? 'success' : 'warning')
      byId(_id).textContent = _text
    }

    function showState() {
      $.ajax({
        type: 'POST',
        url: 'plugins/epeugeot/core/ajax/epeugeot.ajax.php',
        data: { action: 'state' },
        dataType: 'json',
        global: false,
        success: function(data) {
          if (data.state != 'ok') {
            label('ep_account', false, '{{Démon arrêté}}')
            label('ep_remote', false, '{{Démon arrêté}}')
            return
          }
          label('ep_account', data.result.account, data.result.account ? '{{Connecté}}' : '{{Non connecté}}')
          label('ep_remote', data.result.remote, data.result.remote ? '{{Activées}}' : '{{Non activées}}')
        }
      })
    }

    byId('bt_epAuth').addEventListener('click', function() {
      // Ouverte tout de suite, sinon le navigateur bloque la fenêtre
      var page = window.open('', '_blank')
      call({ action: 'authUrl', country: byId('sel_epCountry').value }, function(result) {
        if (page) {
          page.opener = null
          page.location = result.url
        } else {
          window.location = result.url
        }
      })
    })
    byId('bt_epLogin').addEventListener('click', function() {
      $.fn.showAlert({ message: '{{Connexion en cours...}}', level: 'info' })
      call({ action: 'login', country: byId('sel_epCountry').value, code: byId('in_epCode').value }, function(result) {
        byId('in_epCode').value = ''
        $.fn.showAlert({ message: '{{Compte connecté. Véhicules ajoutés :}} ' + result.created + ', {{mis à jour :}} ' + result.updated, level: 'success' })
        showState()
      })
    })
    byId('bt_epLogout').addEventListener('click', function() {
      if (!window.confirm('{{Oublier le compte Peugeot et l\'activation des commandes ?}}')) return
      call({ action: 'logout' }, showState)
    })
    byId('bt_epSms').addEventListener('click', function() {
      call({ action: 'sms' }, function() {
        $.fn.showAlert({ message: '{{SMS demandé à Peugeot}}', level: 'success' })
      })
    })
    byId('bt_epActivate').addEventListener('click', function() {
      if (byId('in_epSms').value.trim() == '' || byId('in_epPin').value.trim() == '') {
        $.fn.showAlert({ message: '{{Saisissez le code du SMS et le code PIN}}', level: 'warning' })
        return
      }
      $.fn.showAlert({ message: '{{Activation en cours...}}', level: 'info' })
      call({ action: 'activate', sms: byId('in_epSms').value, pin: byId('in_epPin').value }, function() {
        byId('in_epSms').value = ''
        byId('in_epPin').value = ''
        $.fn.showAlert({ message: '{{Commandes à distance activées}}', level: 'success' })
        showState()
      })
    })
    showState()

    // Appelée par Jeedom après la sauvegarde
    window.epeugeot_postSaveConfiguration = function() {
      call({ action: 'reload' }, function() {})
    }
  })()
</script>
