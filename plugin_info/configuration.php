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

    <legend><i class="fas fa-charging-station"></i> {{3. Compte de recharge EVC-net}} <span class="label label-default" id="ep_evc">...</span></legend>
    <div class="alert alert-info">{{Facultatif : pour les cartes dont le site se termine par evc-net.com (Electro-Mob, 50five...). Le plugin relève une fois par heure l'énergie et le prix de vos recharges. Le mot de passe est conservé chiffré par Jeedom et n'est envoyé qu'à ce site.}}</div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Adresse du site}}</label>
      <div class="col-md-4"><input class="form-control" id="in_evcUrl" placeholder="https://electro-mob.evc-net.com"></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Identifiant}}</label>
      <div class="col-md-4"><input class="form-control" id="in_evcUser" autocomplete="off"></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Mot de passe}}</label>
      <div class="col-md-4"><input type="password" class="form-control" id="in_evcPassword" autocomplete="new-password"></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Numéro de carte}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif : à remplir seulement si le compte a plusieurs cartes, pour ne garder que celle de ce véhicule.}}"></i></sup>
      </label>
      <div class="col-md-4"><input class="form-control" id="in_evcCard" autocomplete="off"></div>
      <div class="col-md-4">
        <a class="btn btn-success" id="bt_evcConnect"><i class="fas fa-check"></i> {{Connecter}}</a>
        <a class="btn btn-default" id="bt_evcSync"><i class="fas fa-sync"></i> {{Relever}}</a>
        <a class="btn btn-danger" id="bt_evcForget"><i class="fas fa-sign-out-alt"></i> {{Oublier}}</a>
      </div>
    </div>
    <div class="form-group" id="div_evcCode" style="display:none;">
      <label class="col-md-4 control-label">{{Code reçu par e-mail}}</label>
      <div class="col-md-2"><input class="form-control" id="in_evcCode" autocomplete="one-time-code"></div>
      <div class="col-md-3"><a class="btn btn-success" id="bt_evcCode"><i class="fas fa-check"></i> {{Valider le code}}</a></div>
    </div>

    <legend><i class="fas fa-euro-sign"></i> {{4. Tarifs de recharge}}</legend>
    <div class="alert alert-info">{{Recopiez les prix de votre contrat : ils servent à estimer les recharges sans prix facturé. Une case vide n'est pas comptée. Exemple d'heures creuses : 22:30-06:30, 12:00-14:00}}</div>
    <div class="alert alert-warning" id="div_epNoHome" style="display:none;">{{Pour reconnaître les recharges à domicile, renseignez la latitude et la longitude dans Réglages, Système, Configuration, Informations.}}</div>
    <div style="overflow-x:auto;">
      <table class="table table-condensed" id="table_epTariffs">
        <thead><tr><th>{{Service}}</th><th>{{€ par kWh}}</th><th>{{€ par kWh en heures creuses}}</th><th>{{Heures creuses}}</th><th>{{€ par minute}}</th><th>{{€ par recharge}}</th><th></th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Ajouter un service}}</label>
      <div class="col-md-4">
        <input class="form-control" id="in_epService" list="list_epServices" placeholder="{{Choisissez ou saisissez un nom}}">
        <datalist id="list_epServices">
          <?php
          foreach (array('Allego', 'Chargemap', 'Electra', 'Fastned', 'Freshmile', 'Ionity', 'Izivia', 'Lidl', 'Powerdot', 'Tesla Superchargeur', 'TotalEnergies') as $service) {
            echo '<option value="' . $service . '">';
          }
          ?>
        </datalist>
      </div>
      <div class="col-md-2"><a class="btn btn-default" id="bt_epAddTariff"><i class="fas fa-plus"></i> {{Ajouter}}</a></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Service habituel hors domicile}}</label>
      <div class="col-md-4"><select class="form-control" id="sel_epPublic"></select></div>
      <div class="col-md-4"><a class="btn btn-success" id="bt_epTariffs"><i class="fas fa-check"></i> {{Enregistrer les tarifs}}</a></div>
    </div>

    <legend><i class="fas fa-cogs"></i> {{5. Réglages}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Véhicule de la carte de recharge}}</label>
      <div class="col-md-4">
        <select class="configKey form-control" data-l1key="evcVehicle">
          <option value="">{{Le premier véhicule}}</option>
          <?php
          foreach (eqLogic::byType('epeugeot', true) as $eqLogic) {
            echo '<option value="' . $eqLogic->getId() . '">' . htmlspecialchars($eqLogic->getName(), ENT_QUOTES) . '</option>';
          }
          ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Rayon du domicile (mètres)}}</label>
      <div class="col-md-2"><input type="number" min="30" max="5000" class="configKey form-control" data-l1key="homeRadius" placeholder="200"></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Pertes en charge lente (%)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Le compteur délivre plus que ce que la batterie reçoit. 10 % est un ordre de grandeur. Ignoré quand la borne donne l'énergie facturée.}}"></i></sup>
      </label>
      <div class="col-md-2"><input type="number" min="0" max="50" class="configKey form-control" data-l1key="chargeLoss" placeholder="10"></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Enregistrer les positions}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Nécessaire aux trajets sur la carte. Les positions restent dans la base Jeedom, donc aussi dans ses sauvegardes.}}"></i></sup>
      </label>
      <div class="col-md-2"><input type="checkbox" class="configKey" data-l1key="recordPosition"></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Conserver l'historique (mois)}}</label>
      <div class="col-md-2"><input type="number" min="0" max="240" class="configKey form-control" data-l1key="historyMonths" placeholder="{{Toujours}}"></div>
    </div>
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
            label('ep_evc', false, '{{Démon arrêté}}')
            return
          }
          label('ep_account', data.result.account, data.result.account ? '{{Connecté}}' : '{{Non connecté}}')
          label('ep_remote', data.result.remote, data.result.remote ? '{{Activées}}' : '{{Non activées}}')
          var evc = { ok: '{{Connecté}}', code: '{{Code attendu}}', login: '{{À reconnecter}}' }
          label('ep_evc', data.result.evcnet == 'ok', evc[data.result.evcnet] || '{{Non connecté}}')
          byId('div_evcCode').style.display = data.result.evcnet == 'code' ? '' : 'none'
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

    // Compte de recharge
    call({ action: 'evcInfo' }, function(result) {
      byId('in_evcUrl').value = result.url || 'https://electro-mob.evc-net.com'
      byId('in_evcUser').value = result.user
      byId('in_evcCard').value = result.card
      if (result.saved) byId('in_evcPassword').placeholder = '{{Enregistré}}'
    })

    function evcResult(result) {
      byId('in_evcPassword').value = ''
      byId('in_evcCode').value = ''
      if (result.code) $.fn.showAlert({ message: '{{Un code vous a été envoyé par e-mail : saisissez-le ci-dessous}}', level: 'warning' })
      else $.fn.showAlert({ message: '{{Recharges relevées :}} ' + result.count, level: 'success' })
      showState()
    }
    byId('bt_evcConnect').addEventListener('click', function() {
      $.fn.showAlert({ message: '{{Connexion en cours...}}', level: 'info' })
      call({ action: 'evcConnect', url: byId('in_evcUrl').value, user: byId('in_evcUser').value, password: byId('in_evcPassword').value, card: byId('in_evcCard').value }, evcResult)
    })
    byId('bt_evcCode').addEventListener('click', function() {
      call({ action: 'evcCode', code: byId('in_evcCode').value }, evcResult)
    })
    byId('bt_evcSync').addEventListener('click', function() {
      $.fn.showAlert({ message: '{{Lecture en cours...}}', level: 'info' })
      call({ action: 'evcSync' }, evcResult)
    })
    byId('bt_evcForget').addEventListener('click', function() {
      if (!window.confirm('{{Oublier le compte de recharge ? Les recharges déjà relevées sont conservées.}}')) return
      call({ action: 'evcForget' }, function() {
        byId('in_evcUser').value = byId('in_evcPassword').value = byId('in_evcCard').value = ''
        byId('in_evcPassword').placeholder = ''
        setTimeout(showState, 6000) // le démon relit sa configuration
      })
    })

    // Tarifs
    var tariffBody = byId('table_epTariffs').querySelector('tbody')
    var tariffKeys = ['name', 'kwh', 'offpeak', 'hours', 'minute', 'session']

    function readTariffs() {
      return Array.from(tariffBody.children).map(function(row) {
        var tariff = { id: row.dataset.id }
        row.querySelectorAll('input').forEach(function(input) { tariff[input.dataset.key] = input.value })
        return tariff
      })
    }

    function listPublic(_value) {
      var select = byId('sel_epPublic')
      var value = _value || select.value
      select.textContent = ''
      readTariffs().forEach(function(tariff) {
        if (tariff.id != 'home' && tariff.id != '') select.appendChild(new Option(tariff.name, tariff.id))
      })
      select.value = value
      if (select.selectedIndex < 0) select.selectedIndex = 0
    }

    function addTariff(_tariff) {
      var row = document.createElement('tr')
      row.dataset.id = _tariff.id
      tariffKeys.forEach(function(key) {
        var input = document.createElement('input')
        input.className = 'form-control input-sm'
        input.dataset.key = key
        input.setAttribute('aria-label', key)
        input.value = _tariff[key] === undefined ? '' : String(_tariff[key]).replace('.', key == 'name' || key == 'hours' ? '.' : ',')
        row.appendChild(document.createElement('td')).appendChild(input)
      })
      var last = row.appendChild(document.createElement('td'))
      if (['home', 'electromob'].indexOf(_tariff.id) < 0) {
        var remove = last.appendChild(document.createElement('a'))
        remove.className = 'btn btn-xs btn-danger'
        remove.title = '{{Supprimer}}'
        remove.innerHTML = '<i class="fas fa-trash"></i>'
        remove.addEventListener('click', function() {
          row.remove()
          listPublic()
        })
      }
      tariffBody.appendChild(row)
    }
    call({ action: 'tariffs' }, function(result) {
      result.tariffs.forEach(addTariff)
      listPublic(result.public)
      byId('div_epNoHome').style.display = result.home ? 'none' : ''
    })
    byId('bt_epAddTariff').addEventListener('click', function() {
      var name = byId('in_epService').value.trim()
      if (name == '') return
      var id = name.normalize('NFD').toLowerCase().replace(/[^a-z0-9]/g, '').substring(0, 32)
      if (id == '' || readTariffs().some(function(tariff) { return tariff.id == id })) {
        $.fn.showAlert({ message: '{{Ce service existe déjà}}', level: 'warning' })
        return
      }
      addTariff({ id: id, name: name })
      byId('in_epService').value = ''
      listPublic()
    })
    byId('bt_epTariffs').addEventListener('click', function() {
      var all = window.confirm('{{Appliquer aussi ces tarifs aux recharges déjà estimées ? Annuler : ils ne serviront qu\'aux recharges sans coût et aux prochaines.}}') ? 1 : 0
      call({ action: 'saveTariffs', all: all, tariffs: JSON.stringify(readTariffs()), public: byId('sel_epPublic').value }, function() {
        $.fn.showAlert({ message: '{{Tarifs enregistrés}}', level: 'success' })
      })
    })
    showState()

    // Appelée par Jeedom après la sauvegarde
    window.epeugeot_postSaveConfiguration = function() {
      call({ action: 'reload' }, function() {})
    }
  })()
</script>
