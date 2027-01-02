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

    <legend><i class="fas fa-euro-sign"></i> {{4. Combien coûtent vos recharges ?}}</legend>
    <div class="alert alert-info">{{Ces prix servent à calculer le coût affiché dans le panneau Trajets et recharges. Remplissez seulement ce qui vous concerne : le reste peut rester vide.}}</div>
    <div class="form-group" id="div_epPeriod" style="display:none;">
      <label class="col-md-4 control-label">{{Que voulez-vous faire ?}}</label>
      <div class="col-md-7">
        <select class="form-control" id="sel_epPeriod" style="max-width:420px;"></select>
        <div id="div_epFrom" style="margin-top:8px;">{{Nouveaux prix valables à partir du}} <input type="date" class="form-control" id="in_epFrom" style="width:160px;display:inline-block;" aria-label="{{Date de début des nouveaux prix}}"></div>
        <span class="help-block" id="sp_epPeriod" style="margin-bottom:0;"></span>
        <a class="btn btn-default btn-xs" id="bt_epPeriodRemove" style="display:none;"><i class="fas fa-trash"></i> {{Supprimer cette période}}</a>
      </div>
    </div>

    <h4 class="col-md-offset-1"><i class="fas fa-home"></i> {{À la maison}}</h4>
    <div class="alert alert-warning" id="div_epNoHome" style="display:none;">{{Jeedom ne sait pas où est votre maison. Les recharges à domicile seront seulement déduites de celles de vos services. Pour plus de précision, renseignez la latitude et la longitude dans Réglages, Système, Configuration, Informations.}}</div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Mon contrat d'électricité}}</label>
      <div class="col-md-7">
        <label class="radio-inline"><input type="radio" name="ep_contract" id="rd_epBase" checked> {{Un seul prix toute la journée}}</label>
        <label class="radio-inline"><input type="radio" name="ep_contract" id="rd_epHours"> {{Heures pleines / heures creuses}}</label>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label" id="lb_epHome">{{Prix du kWh (TTC)}}</label>
      <div class="col-md-2"><div class="input-group"><input class="form-control" id="in_epHome" inputmode="decimal"><span class="input-group-addon">€</span></div></div>
      <div class="col-md-5 help-block" style="margin:7px 0;">{{Sur votre facture d'électricité : prix du kWh (TTC). Ne comptez pas l'abonnement.}}</div>
    </div>
    <div id="div_epHours" style="display:none;">
      <div class="form-group">
        <label class="col-md-4 control-label">{{Prix du kWh en heures creuses (TTC)}}</label>
        <div class="col-md-2"><div class="input-group"><input class="form-control" id="in_epOffpeak" inputmode="decimal"><span class="input-group-addon">€</span></div></div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Mes heures creuses}}</label>
        <div class="col-md-7">
          <div id="div_epRanges"></div>
          <a class="btn btn-default btn-xs" id="bt_epRange"><i class="fas fa-plus"></i> {{Ajouter une plage}}</a>
          <span class="help-block" style="margin-bottom:0;">{{Elles sont indiquées sur votre facture ou votre compteur.}}</span>
        </div>
      </div>
      <div class="form-group">
        <label class="col-md-4 control-label">{{Mes heures pleines}}</label>
        <div class="col-md-7" style="padding-top:7px;">
          <span id="sp_epPeak"></span>
        </div>
      </div>
    </div>
    <div class="form-group">
      <div class="col-md-offset-4 col-md-7"><strong id="sp_epExample"></strong></div>
    </div>

    <h4 class="col-md-offset-1"><i class="fas fa-credit-card"></i> {{Avec ma carte Electro-Mob}}</h4>
    <div class="form-group">
      <div class="col-md-offset-4 col-md-7" id="div_epCard"></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Prix du kWh (TTC), si le site ne le donne pas}}</label>
      <div class="col-md-2"><div class="input-group"><input class="form-control" id="in_epCard" inputmode="decimal"><span class="input-group-addon">€</span></div></div>
      <div class="col-md-5 help-block" style="margin:7px 0;">{{Facultatif.}}</div>
    </div>

    <h4 class="col-md-offset-1"><i class="fas fa-charging-station"></i> {{Sur d'autres bornes}}</h4>
    <div class="form-group">
      <div class="col-md-offset-4 col-md-7">{{Facultatif. Ajoutez seulement les réseaux que vous utilisez, et recopiez le prix (TTC) affiché dans leur application. La plupart facturent au kWh : laissez les autres cases vides.}}</div>
    </div>
    <div id="div_epOthers"></div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Ajouter un réseau}}</label>
      <div class="col-md-3">
        <input class="form-control" id="in_epService" list="list_epServices" placeholder="{{Ionity, Tesla...}}">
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
    <div class="form-group" id="div_epPublic" style="display:none;">
      <label class="col-md-4 control-label">{{Hors de la maison, je charge le plus souvent avec}}</label>
      <div class="col-md-3"><select class="form-control" id="sel_epPublic"></select></div>
      <div class="col-md-5 help-block" style="margin:7px 0;">{{Choisi d'office pour une nouvelle recharge. Vous pouvez le corriger dans le panneau.}}</div>
    </div>

    <div class="form-group">
      <div class="col-md-offset-4 col-md-7">
        <a class="btn btn-success" id="bt_epTariffs"><i class="fas fa-check"></i> {{Enregistrer mes prix}}</a>
        <span class="label label-warning" id="sp_epUnsaved" style="display:none;">{{Modifications non enregistrées}}</span>
      </div>
    </div>

    <legend><i class="fas fa-gas-pump"></i> {{5. Comparer avec une voiture à carburant (facultatif)}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Consommation de cette voiture}}</label>
      <div class="col-md-7">
        <input class="form-control" id="in_epFuelRate" inputmode="decimal" placeholder="6,5" style="width:90px;display:inline-block;"> {{litres aux 100 km}}
        <span class="help-block" style="margin-bottom:0;">{{Par exemple celle de votre ancienne voiture. Le panneau affiche alors vos économies. Case vide : pas de comparaison.}}</span>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Prix du litre (TTC)}}</label>
      <div class="col-md-7">
        <select class="form-control" id="sel_epFuelKind" aria-label="{{Prix du litre (TTC)}}" style="width:auto;max-width:100%;margin-bottom:6px;">
          <option value="gazole">{{Prix moyen en France, mois par mois : gazole}}</option>
          <option value="sp95e10">{{Prix moyen en France, mois par mois : SP95-E10}}</option>
          <option value="sp95">{{Prix moyen en France, mois par mois : SP95}}</option>
          <option value="">{{Mes propres prix}}</option>
        </select>
        <span class="help-block" id="span_epFuelAverage" style="margin-bottom:0;"></span>
        <div id="div_epFuelOwn">
        <div id="div_epFuel"></div>
        <a class="btn btn-default btn-sm" id="bt_epFuelAdd"><i class="fas fa-plus"></i> {{Le prix a changé}}</a>
        <span class="help-block" style="margin-bottom:0;">{{Chaque prix vaut jusqu'à la date du suivant : ajouter un prix ne change pas les économies déjà calculées avant sa date.}}</span>
        </div>
      </div>
    </div>
    <div class="form-group">
      <div class="col-md-offset-4 col-md-7"><a class="btn btn-success" id="bt_epFuelSave"><i class="fas fa-check"></i> {{Enregistrer la comparaison}}</a></div>
    </div>

    <legend><i class="fas fa-cogs"></i> {{6. Réglages}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Véhicule de la carte de recharge}}</label>
      <div class="col-md-4">
        <select class="configKey form-control" data-l1key="evcVehicle">
          <option value="">{{Le premier véhicule}}</option>
          <?php
          foreach (epeugeot::vehicles() as $eqLogic) {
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
          byId('div_epCard').textContent = data.result.evcnet == 'ok'
            ? '{{Rien à remplir : votre compte est connecté, le prix de chaque recharge est lu sur le site.}}'
            : '{{Le plus simple : connectez votre compte dans la partie 3. Le prix de chaque recharge sera lu sur le site, sans rien saisir ici.}}'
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
      else if (result.count == 0) {
        $.fn.showAlert({ message: '{{Compte connecté, mais aucune recharge terminée trouvée. Lignes reçues du site :}} ' + result.rows
          + '. {{Videz la case du numéro de carte si elle est remplie, puis recommencez. Le détail est dans le log epeugeotd.}}', level: 'warning' })
      } else $.fn.showAlert({ message: '{{Recharges relevées :}} ' + result.count, level: 'success' })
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

    // Prix des recharges
    var tariffs = { home: { id: 'home', name: '{{Domicile}}' }, electromob: { id: 'electromob', name: 'Electro-Mob' } }

    function price(_value) {
      return _value === undefined ? '' : String(_value).replace('.', ',')
    }

    function parsePrice(_text) {
      var value = parseFloat(String(_text).replace(',', '.'))
      return isFinite(value) && value >= 0 ? value : null
    }

    function addRange(_from, _to) {
      var line = document.createElement('div')
      line.style.marginBottom = '5px'
      ;[['{{de}} ', _from], [' {{à}} ', _to]].forEach(function(part) {
        line.appendChild(document.createTextNode(part[0]))
        var input = document.createElement('input')
        input.type = 'time'
        input.className = 'form-control'
        input.style.cssText = 'width:120px;display:inline-block;'
        input.setAttribute('aria-label', part[0].trim())
        input.value = part[1] || ''
        line.appendChild(input)
      })
      byId('div_epRanges').appendChild(line)
    }

    /* Une plage vidée est ignorée ; « 22:30-06:30, 12:00-14:00 » est le format attendu par le plugin */
    function readRanges() {
      return Array.from(byId('div_epRanges').children).map(function(line) {
        return Array.from(line.querySelectorAll('input')).map(function(input) { return input.value })
      }).filter(function(range) { return range[0] && range[1] }).map(function(range) { return range.join('-') }).join(', ')
    }

    function addOther(_tariff) {
      var line = document.createElement('div')
      line.className = 'form-group'
      line.dataset.id = _tariff.id
      var title = line.appendChild(document.createElement('label'))
      title.className = 'col-md-4 control-label'
      title.textContent = _tariff.name
      ;[['kwh', '{{€ par kWh (TTC)}}'], ['minute', '{{€ par minute}}'], ['session', '{{€ par recharge}}']].forEach(function(field) {
        var column = line.appendChild(document.createElement('div'))
        column.className = field[0] == 'kwh' ? 'col-md-3' : 'col-md-2'
        var group = column.appendChild(document.createElement('div'))
        group.className = 'input-group'
        var input = group.appendChild(document.createElement('input'))
        input.className = 'form-control'
        input.inputMode = 'decimal'
        input.dataset.key = field[0]
        input.setAttribute('aria-label', _tariff.name + ' ' + field[1])
        input.value = price(_tariff[field[0]])
        var unit = group.appendChild(document.createElement('span'))
        unit.className = 'input-group-addon'
        unit.textContent = field[1]
      })
      var remove = line.appendChild(document.createElement('a'))
      remove.className = 'btn btn-danger btn-sm'
      remove.title = '{{Supprimer}}'
      remove.innerHTML = '<i class="fas fa-trash"></i>'
      remove.addEventListener('click', function() {
        line.remove()
        delete tariffs[_tariff.id]
        changed()
      })
      byId('div_epOthers').appendChild(line)
    }

    // Chaque période garde ses prix : en changer ne touche pas aux recharges d'avant
    var periods = []
    var today = ''

    function showDate(_date) {
      return _date.split('-').reverse().join('/')
    }

    function hasPrice(_tariff) {
      return _tariff.kwh !== undefined || _tariff.minute !== undefined || _tariff.session !== undefined
    }

    /* Prix en vigueur à une date */
    function tariffsOn(_date) {
      return periods.filter(function(period) { return period.from <= _date }).pop().tariffs
    }

    function listPeriods() {
      var select = byId('sel_epPeriod')
      select.textContent = ''
      select.appendChild(new Option('{{Mes prix changent}}', 'new'))
      periods.forEach(function(period, index) {
        var next = periods[index + 1]
        var name = period.from == '' ? (next ? '{{avant le}} ' + showDate(next.from) : '{{depuis toujours}}') : '{{à partir du}} ' + showDate(period.from) + (next ? ' {{et avant le}} ' + showDate(next.from) : '')
        select.add(new Option('{{Corriger les prix}} ' + name, period.from || 'start'), 1)
      })
      byId('in_epFrom').value = today
      byId('div_epPeriod').style.display = periods.some(function(period) { return period.tariffs.some(hasPrice) }) ? '' : 'none'
    }

    function choosePeriod() {
      var value = byId('sel_epPeriod').value
      byId('div_epFrom').style.display = value == 'new' ? '' : 'none'
      byId('bt_epPeriodRemove').style.display = value == 'new' || value == 'start' ? 'none' : ''
      byId('sp_epPeriod').textContent = value == 'new' ? '{{Les recharges faites avant cette date gardent leur prix.}}'
        : '{{Pour une erreur de saisie. Les coûts estimés de cette période seront recalculés ; un prix facturé ou saisi à la main ne change pas.}}'
      fillTariffs(tariffsOn(value == 'new' ? today : value == 'start' ? '' : value))
      byId('sp_epUnsaved').style.display = 'none'
    }

    function loadTariffs(_first) {
      call({ action: 'tariffs' }, function(result) {
        periods = result.periods
        today = result.today
        listPeriods()
        choosePeriod()
        if (!_first) return
        listPublic(result.public)
        refreshTariffs()
        byId('div_epNoHome').style.display = result.home ? 'none' : ''
      })
    }

    function readTariffs() {
      var hours = byId('rd_epHours').checked
      Object.assign(tariffs.home, { kwh: byId('in_epHome').value, offpeak: hours ? byId('in_epOffpeak').value : '', hours: hours ? readRanges() : '' })
      tariffs.electromob.kwh = byId('in_epCard').value
      Array.from(byId('div_epOthers').children).forEach(function(line) {
        line.querySelectorAll('input').forEach(function(input) { tariffs[line.dataset.id][input.dataset.key] = input.value })
      })
      return Object.keys(tariffs).map(function(id) { return tariffs[id] })
    }

    function listPublic(_value) {
      var select = byId('sel_epPublic')
      var value = _value || select.value
      select.textContent = ''
      Object.keys(tariffs).forEach(function(id) {
        if (id != 'home') select.appendChild(new Option(tariffs[id].name, id))
      })
      select.value = value
      if (select.selectedIndex < 0) select.selectedIndex = 0
      byId('div_epPublic').style.display = select.options.length > 1 ? '' : 'none'
    }

    /* Heures pleines : ce que les plages creuses laissent dans la journée */
    function peakText() {
      var cheap = new Array(1440).fill(false)
      var ranges = readRanges()
      if (ranges == '') return '{{Le reste de la journée, calculé quand vous aurez saisi vos heures creuses.}}'
      ranges.split(', ').forEach(function(range) {
        var ends = range.split('-').map(function(time) { return Number(time.substring(0, 2)) * 60 + Number(time.substring(3)) })
        for (var minute = ends[0]; minute != ends[1]; minute = (minute + 1) % 1440) cheap[minute] = true
      })
      var clock = function(minute) { return String(Math.floor(minute / 60)).padStart(2, '0') + ':' + String(minute % 60).padStart(2, '0') }
      var result = []
      for (var start = 0; start < 1440; start++) {
        if (cheap[start] || !cheap[(start + 1439) % 1440]) continue
        var end = start
        while (!cheap[end]) end = (end + 1) % 1440
        result.push('{{de}} ' + clock(start) + ' {{à}} ' + clock(end))
      }
      return result.join(', ')
    }

    function refreshTariffs() {
      byId('sp_epPeak').textContent = peakText()
      var hours = byId('rd_epHours').checked
      byId('div_epHours').style.display = hours ? '' : 'none'
      byId('lb_epHome').textContent = hours ? '{{Prix du kWh en heures pleines (TTC)}}' : '{{Prix du kWh (TTC)}}'
      var euros = function(_price) { return (_price * 30).toFixed(2).replace('.', ',') + ' €' }
      var full = parsePrice(byId('in_epHome').value)
      var off = parsePrice(byId('in_epOffpeak').value)
      var text = ''
      if (full !== null) {
        text = '{{Exemple : 30 kWh coûtent}} ' + euros(full)
        if (hours && off !== null) text += ' {{en heures pleines,}} ' + euros(off) + ' {{en heures creuses}}'
        text += '.'
        if (full > 2) text += ' {{Ce prix semble trop élevé : saisissez-le en euros, par exemple 0,20 et non 20.}}'
      }
      byId('sp_epExample').textContent = text
      listPublic()
    }

    function changed() {
      byId('sp_epUnsaved').style.display = ''
      refreshTariffs()
    }

    // Prête avant la lecture des prix : une erreur ne doit pas empêcher la saisie
    addRange()
    refreshTariffs()
    ;['in_epHome', 'in_epOffpeak', 'in_epCard', 'rd_epBase', 'rd_epHours', 'div_epRanges', 'div_epOthers', 'sel_epPublic'].forEach(function(id) {
      byId(id).addEventListener('input', changed)
    })
    function fillTariffs(_list) {
      tariffs = { home: { id: 'home', name: '{{Domicile}}' }, electromob: { id: 'electromob', name: 'Electro-Mob' } }
      byId('div_epOthers').textContent = ''
      _list.forEach(function(source) {
        var tariff = Object.assign({}, source)
        tariffs[tariff.id] = tariff
        if (tariff.id != 'home' && tariff.id != 'electromob') addOther(tariff)
      })
      byId('in_epHome').value = price(tariffs.home.kwh)
      byId('in_epOffpeak').value = price(tariffs.home.offpeak)
      byId('in_epCard').value = price(tariffs.electromob.kwh)
      byId('rd_epHours').checked = tariffs.home.offpeak !== undefined || !!tariffs.home.hours
      byId('rd_epBase').checked = !byId('rd_epHours').checked
      byId('div_epRanges').textContent = ''
      ;(tariffs.home.hours || '-').split(/\s*[,;]\s*/).forEach(function(range) {
        var ends = range.split(/\s*-\s*/).map(function(time) {
          var parts = time.match(/^(\d{1,2})[:hH](\d{2})?$/)
          return parts ? parts[1].padStart(2, '0') + ':' + (parts[2] || '00') : ''
        })
        addRange(ends[0], ends[1])
      })
      refreshTariffs()
    }
    byId('sel_epPeriod').addEventListener('change', choosePeriod)
    byId('bt_epPeriodRemove').addEventListener('click', function() {
      if (!window.confirm('{{Supprimer cette période ? Les prix de la période précédente la remplacent, et les coûts estimés sont recalculés.}}')) return
      call({ action: 'removeTariffs', from: byId('sel_epPeriod').value }, function() { loadTariffs() })
    })
    loadTariffs(true)
    byId('bt_epRange').addEventListener('click', function() { addRange() })
    byId('bt_epAddTariff').addEventListener('click', function() {
      var name = byId('in_epService').value.trim()
      if (name == '') return
      var id = name.normalize('NFD').toLowerCase().replace(/[^a-z0-9]/g, '').substring(0, 32)
      if (id == '' || tariffs[id]) {
        $.fn.showAlert({ message: '{{Ce réseau existe déjà}}', level: 'warning' })
        return
      }
      tariffs[id] = { id: id, name: name }
      addOther(tariffs[id])
      byId('in_epService').value = ''
      changed()
    })
    byId('bt_epTariffs').addEventListener('click', function() {
      var list = readTariffs()
      if (byId('rd_epHours').checked && (parsePrice(tariffs.home.offpeak) === null || tariffs.home.hours == '')) {
        $.fn.showAlert({ message: '{{Heures creuses : indiquez le prix et au moins une plage horaire, ou choisissez « Un seul prix »}}', level: 'warning' })
        return
      }
      var from = byId('sel_epPeriod').value == 'new' ? byId('in_epFrom').value : byId('sel_epPeriod').value
      if (!from) {
        $.fn.showAlert({ message: '{{Choisissez la date de début des nouveaux prix}}', level: 'warning' })
        return
      }
      call({ action: 'saveTariffs', from: from, tariffs: JSON.stringify(list), public: byId('sel_epPublic').value }, function() {
        loadTariffs()
        $.fn.showAlert({ message: '{{Prix enregistrés}}', level: 'success' })
      })
    })
    // Comparaison avec une voiture à carburant
    function addFuelPrice(_from, _price) {
      var line = byId('div_epFuel').appendChild(document.createElement('div'))
      line.style.marginBottom = '6px'
      var input = function(_label, _width, _value, _type) {
        var field = document.createElement('input')
        field.className = 'form-control'
        field.type = _type || 'text'
        field.value = _value
        field.setAttribute('aria-label', _label)
        field.style.cssText = 'width:' + _width + 'px;display:inline-block;'
        return field
      }
      var price = input('{{Prix du litre}}', 90, _price === '' ? '' : String(_price).replace('.', ','))
      price.inputMode = 'decimal'
      price.placeholder = '1,70'
      price.dataset.key = 'price'
      line.append(price, ' {{€ / litre}} ')
      if (_from === null) {
        line.append('{{depuis le début}}')
        return
      }
      var from = input('{{À partir du}}', 160, _from, 'date')
      from.dataset.key = 'from'
      var remove = document.createElement('a')
      remove.className = 'btn btn-default btn-xs'
      remove.title = '{{Supprimer ce prix}}'
      remove.innerHTML = '<i class="fas fa-trash"></i>'
      remove.addEventListener('click', function() { line.remove() })
      line.append('{{à partir du}} ', from, ' ', remove)
    }
    var fuelKind = byId('sel_epFuelKind')
    var fuelSaved = null
    function showFuelKind() {
      byId('div_epFuelOwn').style.display = fuelKind.value == '' ? '' : 'none'
      var last = fuelSaved && fuelSaved.kind == fuelKind.value ? fuelSaved.last : null
      byId('span_epFuelAverage').textContent = fuelKind.value == '' ? '' : '{{Chaque mois prend son propre prix moyen, publié par l\'Insee. Un mois pas encore publié prend le dernier prix connu, puis se corrige une fois.}}'
        + (last ? ' {{Dernier prix connu :}} ' + last.price.toFixed(2).replace('.', ',') + ' € (' + last.month.split('-').reverse().join('/') + ').' : '')
    }
    fuelKind.addEventListener('change', showFuelKind)
    function loadFuel() {
      call({ action: 'fuel' }, function(result) {
        fuelSaved = result
        fuelKind.value = result ? result.kind : 'gazole'
        showFuelKind()
        byId('div_epFuel').textContent = ''
        byId('in_epFuelRate').value = result ? String(result.rate).replace('.', ',') : ''
        ;(result && result.prices.length ? result.prices : [{ price: '' }]).forEach(function(item, index) { addFuelPrice(index == 0 ? null : item.from, item.price) })
      })
    }
    loadFuel()
    byId('bt_epFuelAdd').addEventListener('click', function() {
      var now = new Date()
      addFuelPrice([now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-'), '')
      byId('div_epFuel').lastElementChild.querySelector('input').focus()
    })
    byId('bt_epFuelSave').addEventListener('click', function() {
      var prices = Array.from(byId('div_epFuel').children).map(function(line) {
        var from = line.querySelector('[data-key=from]')
        return { from: from ? from.value : '', price: line.querySelector('[data-key=price]').value, dated: from !== null }
      })
      if (fuelKind.value == '' && prices.some(function(item) { return item.dated && item.from == '' })) {
        $.fn.showAlert({ message: '{{Choisissez la date de chaque nouveau prix}}', level: 'warning' })
        return
      }
      call({ action: 'saveFuel', kind: fuelKind.value, rate: byId('in_epFuelRate').value, prices: JSON.stringify(prices) }, function() {
        loadFuel()
        $.fn.showAlert({ message: '{{Comparaison enregistrée}}', level: 'success' })
      })
    })
    showState()

    // Appelée par Jeedom après la sauvegarde
    window.epeugeot_postSaveConfiguration = function() {
      call({ action: 'reload' }, function() {})
    }
  })()
</script>
