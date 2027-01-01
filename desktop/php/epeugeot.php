<?php
/* This file is part of the Jeedom plugin epeugeot.
 * Licensed under the GNU General Public License v3 or later.
 */
if (!isConnect('admin')) {
	throw new Exception('{{401 - Accès non autorisé}}');
}
// Déclaration des variables obligatoires
$plugin = plugin::byId('epeugeot');
sendVarToJS('eqType', $plugin->getId());
$themes = array();
foreach (epeugeot::themes() as $theme => $logicalIds) {
	$themes += array_fill_keys($logicalIds, __($theme, __FILE__));
}
sendVarToJS('epeugeotThemes', $themes);
sendVarToJS('epeugeotHelps', epeugeot::helps());
$eqLogics = eqLogic::byType($plugin->getId());
?>

<div class="row row-overflow">
	<!-- Page d'accueil du plugin -->
	<div class="col-xs-12 eqLogicThumbnailDisplay">
		<legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
		<!-- Boutons de gestion du plugin -->
		<div class="eqLogicThumbnailContainer">
			<div class="cursor logoPrimary" id="bt_epeugeotSync">
				<i class="fas fa-sync"></i>
				<br>
				<span>{{Synchroniser}}</span>
			</div>
			<div class="cursor logoSecondary" id="bt_epeugeotWidget">
				<i class="fas fa-palette"></i>
				<br>
				<span>{{Ajouter un widget}}</span>
			</div>
			<a class="cursor logoSecondary" href="index.php?v=d&m=epeugeot&p=panel">
				<i class="fas fa-route"></i>
				<br>
				<span>{{Trajets et recharges}}</span>
			</a>
			<div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
				<i class="fas fa-wrench"></i>
				<br>
				<span>{{Configuration}}</span>
			</div>
		</div>
		<legend><i class="fas fa-table"></i> {{Mes véhicules}}</legend>
		<?php
		if (count($eqLogics) == 0) {
			echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun véhicule. Connectez votre compte Peugeot dans la configuration du plugin}}</div>';
		} else {
			// Champ de recherche
			echo '<div class="input-group" style="margin:5px;">';
			echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
			echo '<div class="input-group-btn">';
			echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
			echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
			echo '</div>';
			echo '</div>';
			// Véhicules et compte de recharge, puis widgets
			$widgets = epeugeot::widgets();
			foreach (array(array_udiff($eqLogics, $widgets, function ($_a, $_b) {
				return $_a->getId() - $_b->getId();
			}), $widgets) as $index => $group) {
				if ($index == 1) {
					echo '<legend><i class="fas fa-palette"></i> {{Widgets pour les Designs}}</legend>';
				}
				echo '<div class="eqLogicThumbnailContainer">';
				foreach ($group as $eqLogic) {
					$opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
					echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
					echo '<img src="' . $eqLogic->getImage() . '" onerror="this.onerror=null;this.src=\'plugins/epeugeot/plugin_info/epeugeot_icon.png\'"/>';
					echo '<br>';
					echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
					echo '<span class="hiddenAsCard displayTableRight hidden">';
					echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
					echo '</span>';
					echo '</div>';
				}
				if ($index == 1 && count($widgets) == 0) {
					echo '<span>{{Aucun pour l\'instant : cliquez sur Ajouter un widget.}}</span>';
				}
				echo '</div>';
			}
		}
		?>
	</div> <!-- /.eqLogicThumbnailDisplay -->

	<!-- Page de présentation de l'équipement -->
	<div class="col-xs-12 eqLogic" style="display: none;">
		<!-- barre de gestion de l'équipement -->
		<div class="input-group pull-right" style="display:inline-flex;">
			<span class="input-group-btn">
				<!-- Les balises <a></a> sont volontairement fermées à la ligne suivante pour éviter les espaces entre les boutons. Ne pas modifier -->
				<a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
				</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
				</a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
				</a>
			</span>
		</div>
		<!-- Onglets -->
		<ul class="nav nav-tabs" role="tablist">
			<li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
			<li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Equipement}}</a></li>
			<li role="presentation" class="epVehicle"><a href="#climatetab" aria-controls="climatetab" role="tab" data-toggle="tab"><i class="fas fa-fan"></i> {{Préconditionnement}}</a></li>
			<li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
		</ul>
		<div class="tab-content">
			<!-- Onglet de configuration de l'équipement -->
			<div role="tabpanel" class="tab-pane active" id="eqlogictab">
				<!-- Partie gauche de l'onglet "Equipements" -->
				<!-- Paramètres généraux et spécifiques de l'équipement -->
				<style>
					/* Widget : réglages à gauche, aperçu à droite, qui reste à l'écran quand la liste défile */
					.epSplit { display: flex; align-items: stretch; }
					.epSplit::before, .epSplit::after { display: none; }
					.epSplit > div { float: none; flex: 1 1 50%; width: 50%; min-width: 0; }
					#div_epeugeotStage { position: sticky; top: 10px; z-index: 5; }
					#div_epeugeotPreview { display: inline-block; max-width: 100%; box-sizing: border-box; padding: 16px; border-radius: 8px; pointer-events: none; }
					.epParts { column-width: 190px; column-gap: 16px; }
					.epParts > div { break-inside: avoid; margin-bottom: 8px; }
					.epParts label { display: block; margin: 0 !important; }
					@media (max-width: 767px) {
						/* Petit écran : l'aperçu passe au-dessus et y reste */
						.epSplit { flex-direction: column-reverse; justify-content: flex-end; }
						.epSplit > div { width: 100%; flex: none; }
						.epSplit > .epStageColumn { position: sticky; top: 0; z-index: 5; background: rgb(var(--bg-color, 255, 255, 255)); }
						#div_epeugeotStage { position: static; }
						#div_epeugeotStage .help-block { display: none; }
					}
				</style>
				<form class="form-horizontal">
					<fieldset id="div_epeugeotColumns">
						<div class="col-lg-6">
							<legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
									<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Objet parent}}</label>
								<div class="col-sm-6">
									<select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
										<option value="">{{Aucun}}</option>
										<?php
										$options = '';
										foreach ((jeeObject::buildTree(null, false)) as $object) {
											$options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
										}
										echo $options;
										?>
									</select>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Catégorie}}</label>
								<div class="col-sm-6">
									<?php
									foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
										echo '<label class="checkbox-inline">';
										echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
										echo '</label>';
									}
									?>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Options}}</label>
								<div class="col-sm-6">
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
								</div>
							</div>
							<div class="epWidgetForm" style="display:none;">
								<div class="form-group">
									<label class="col-sm-4 control-label">{{Widget à afficher}}</label>
									<div class="col-sm-6">
										<select class="eqLogicAttr form-control epPreview" data-l1key="configuration" data-l2key="widgetType">
											<?php
											foreach (epeugeot::widgetTypes() as $type => $name) {
												echo '<option value="' . $type . '">' . $name . '</option>';
											}
											?>
										</select>
									</div>
								</div>
								<div class="form-group">
									<label class="col-sm-4 control-label">{{Véhicule}}</label>
									<div class="col-sm-6">
										<select class="eqLogicAttr form-control epPreview" data-l1key="configuration" data-l2key="widgetVehicle">
											<?php
											foreach (epeugeot::vehicles() as $vehicle) {
												echo '<option value="' . $vehicle->getId() . '">' . htmlspecialchars($vehicle->getName()) . '</option>';
											}
											?>
										</select>
									</div>
								</div>
								<div class="form-group" id="div_epeugeotView">
									<label class="col-sm-4 control-label">{{Image de la voiture}}
										<sup><i class="fas fa-question-circle tooltips" title="{{Peugeot fournit des photos de votre véhicule, sous plusieurs angles. Si une seule est proposée, cliquez sur Synchroniser dans la page du plugin.}}"></i></sup>
									</label>
									<div class="col-sm-6">
										<select class="eqLogicAttr form-control epPreview" data-l1key="configuration" data-l2key="widgetView">
											<?php
											$views = 1;
											foreach (epeugeot::vehicles() as $vehicle) {
												$views = max($views, count($vehicle->pictures()));
											}
											for ($view = 0; $view < $views; $view++) {
												echo '<option value="' . $view . '">{{Photo Peugeot}} ' . ($view + 1) . '</option>';
											}
											?>
											<option value="drawing">{{Dessin du plugin}}</option>
										</select>
									</div>
								</div>
								<div class="form-group">
									<label class="col-sm-4 control-label">{{Couleur du texte}}</label>
									<div class="col-sm-6">
										<select class="eqLogicAttr form-control epPreview" data-l1key="configuration" data-l2key="widgetText">
											<option value="light">{{Clair, pour un fond sombre}}</option>
											<option value="dark">{{Foncé, pour un fond clair}}</option>
											<option value="theme">{{Selon le thème de Jeedom}}</option>
										</select>
									</div>
								</div>
								<div class="form-group">
									<label class="col-sm-4 control-label">{{Taille (pixels)}}
										<sup><i class="fas fa-question-circle tooltips" title="{{Une taille saisie ici s'applique partout, et la souris ne la change plus dans le Design. Case vide : taille automatique, modifiable dans le Design.}}"></i></sup>
									</label>
									<div class="col-sm-6">
										<input type="number" min="40" max="3000" class="eqLogicAttr form-control epPreview" data-l1key="configuration" data-l2key="widgetWidth" placeholder="{{Largeur}}" aria-label="{{Largeur}}" style="width:110px;display:inline-block;"> ×
										<input type="number" min="40" max="3000" class="eqLogicAttr form-control epPreview" data-l1key="configuration" data-l2key="widgetHeight" placeholder="{{Hauteur}}" aria-label="{{Hauteur}}" style="width:110px;display:inline-block;">
									</div>
								</div>
								<div class="form-group">
									<label class="col-sm-4 control-label">{{À afficher}}</label>
									<div class="col-sm-8">
										<a class="btn btn-default btn-xs epPartsAll" data-all="1">{{Tout cocher}}</a> <a class="btn btn-default btn-xs epPartsAll" data-all="0">{{Tout décocher}}</a>
										<input type="text" class="eqLogicAttr epPreview" data-l1key="configuration" data-l2key="widgetHide" style="display:none;">
										<?php
										foreach (epeugeot::widgetParts() as $type => $groups) {
											echo '<div class="epParts" data-type="' . $type . '" style="display:none;">';
											foreach ($groups as $group => $parts) {
												echo '<div>' . ($group == '' ? '' : '<b style="display:block;">' . $group . '</b>');
												foreach ($parts as $part => $name) {
													echo '<label class="checkbox-inline"><input type="checkbox" value="' . $part . '" checked> ' . $name . '</label> ';
												}
												echo '</div>';
											}
											echo '</div>';
										}
										?>
										<div class="help-block">{{Un élément coché n'apparaît que si votre véhicule donne l'information, et si la commande est aussi cochée « Afficher » dans l'onglet Commandes du véhicule.}}</div>
									</div>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Description}}</label>
								<div class="col-sm-6">
									<textarea class="form-control eqLogicAttr autogrow" data-l1key="comment"></textarea>
								</div>
							</div>
						</div>

						<!-- Partie droite de l'onglet "Équipement" -->
						<div class="col-lg-6 epStageColumn">
							<div id="div_epeugeotStage" class="epWidgetForm" style="display:none;">
								<legend><i class="fas fa-eye"></i> {{Aperçu}} <small id="span_epeugeotZoom"></small></legend>
								<div id="div_epeugeotPreview"></div>
								<div class="help-block">{{Le fond est transparent : la couleur autour n'est là que pour l'aperçu. Sauvegardez, puis ajoutez cet équipement à votre Design.}}</div>
							</div>
							<legend class="epNotWidget"><i class="fas fa-info"></i> {{Informations}}</legend>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Modèle}}</label>
								<div class="col-sm-8">
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="label" style="white-space:normal;"></span>
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Motorisation}}</label>
								<div class="col-sm-8">
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="motorization" style="white-space:normal;"></span>
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Numéro de série (VIN)}}</label>
								<div class="col-sm-8">
									<span class="eqLogicAttr label label-info" data-l1key="logicalId" style="white-space:normal;"></span>
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Services de l'abonnement}}</label>
								<div class="col-sm-8">
									<span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="services" style="white-space:normal;"></span>
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Limite de charge (%)}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Jeedom arrête la charge quand ce niveau est atteint. 100 pour ne pas limiter. Demande les commandes à distance.}}"></i></sup>
								</label>
								<div class="col-sm-3">
									<input type="number" min="50" max="100" step="5" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="chargeLimit" placeholder="100">
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Envoyer les notifications par}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Commande qui envoie les messages : application mobile, mail, Telegram... Elle sert à la fin de charge et au contrôle technique. Vide : pas de message de fin de charge, et rappel du contrôle technique dans le centre de messages de Jeedom.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<div class="input-group">
										<input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="notifyCmd" id="in_epeugeotNotify" placeholder="{{Aucune commande}}">
										<span class="input-group-btn">
											<a class="btn btn-default" id="bt_epeugeotNotify" title="{{Choisir la commande}}"><i class="fas fa-list-alt"></i></a>
											<a class="btn btn-default roundedRight" id="bt_epeugeotNotifyTest"><i class="fas fa-rss"></i> {{Essayer}}</a>
										</span>
									</div>
									<div class="help-block">{{Sauvegardez avant d'essayer.}}</div>
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Dernier contrôle technique}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Date du dernier contrôle passé. Après chaque contrôle, mettez-la à jour : le rappel suivant se règle tout seul.}}"></i></sup>
								</label>
								<div class="col-sm-3">
									<input type="date" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="inspectionDate" aria-label="{{Dernier contrôle technique}}">
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Première mise en circulation}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Case B de la carte grise. Utile seulement si le véhicule n'a pas encore passé de contrôle : le premier est à faire avant ses quatre ans.}}"></i></sup>
								</label>
								<div class="col-sm-3">
									<input type="date" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="registrationDate" aria-label="{{Première mise en circulation}}">
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Rappel du contrôle technique}}</label>
								<div class="col-sm-8">
									{{Prévenir}} <input type="number" min="1" max="365" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="inspectionNotice" placeholder="30" aria-label="{{Jours avant la date limite}}" style="width:75px;display:inline-block;"> {{jours avant}},
									{{contrôle tous les}} <input type="number" min="1" max="10" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="inspectionYears" placeholder="2" aria-label="{{Années entre deux contrôles}}" style="width:65px;display:inline-block;"> {{ans}}
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Compteur de la prise}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Commande Jeedom qui mesure la prise ou la borne de la voiture, et rien d'autre. Les kWh des recharges à la maison sont alors mesurés au lieu d'être estimés.}}"></i></sup>
								</label>
								<div class="col-sm-6">
									<div class="input-group">
										<input type="text" class="eqLogicAttr form-control roundedLeft" data-l1key="configuration" data-l2key="meterCmd" id="in_epeugeotMeter" placeholder="{{Aucun : énergie estimée}}">
										<span class="input-group-btn">
											<a class="btn btn-default" id="bt_epeugeotMeter" title="{{Choisir la commande}}"><i class="fas fa-list-alt"></i></a>
											<a class="btn btn-default roundedRight" id="bt_epeugeotMeterTest"><i class="fas fa-check"></i> {{Vérifier}}</a>
										</span>
									</div>
									<select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="meterUnit" aria-label="{{Ce que mesure la commande}}" style="margin-top:5px;">
										<option value="">{{Mesure : d'après l'unité de la commande}}</option>
										<option value="kWh">{{Énergie en kWh (le plus précis)}}</option>
										<option value="Wh">{{Énergie en Wh (le plus précis)}}</option>
										<option value="W">{{Puissance en W}}</option>
										<option value="kW">{{Puissance en kW}}</option>
										<option value="A">{{Intensité en A (230 V monophasé, approximatif)}}</option>
									</select>
									<div class="help-block">{{Sauvegardez avant de vérifier ou de chercher.}}</div>
									<label class="checkbox-inline" style="margin-bottom:8px;"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="meterAuto">{{Ajouter seul les recharges que Peugeot n'a pas signalées}}
										<sup><i class="fas fa-question-circle tooltips" title="{{Chaque heure, les recharges des trois derniers jours vues seulement par le compteur sont ajoutées à la maison. À cocher si le compteur ne mesure que la voiture.}}"></i></sup></label><br>
									<a class="btn btn-default btn-sm" id="bt_epeugeotMeterHistory"><i class="fas fa-history"></i> {{Voir les recharges du compteur}}</a>
									<div id="div_epeugeotMeter" style="margin-top:8px;"></div>
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Capacité utile (kWh)}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Sert à estimer l'énergie des recharges. Vide : valeur annoncée par Peugeot.}}"></i></sup>
								</label>
								<div class="col-sm-3">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="batteryCapacity">
								</div>
							</div>
							<div class="form-group epVehicle">
								<label class="col-sm-4 control-label">{{Tuile}}</label>
								<div class="col-sm-8">
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="widgetStandard">{{Utiliser la tuile standard de Jeedom}}</label>
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="hidePicture">{{Masquer la photo}}</label>
								</div>
							</div>
							<div class="form-group epService" style="display:none;">
								<label class="col-sm-4 control-label">{{Compte de recharge}}</label>
								<div class="col-sm-8">{{Cet équipement est mis à jour par le relevé du compte, une fois par heure. Le compte se règle dans la configuration du plugin.}}</div>
							</div>
						</div>
					</fieldset>
				</form>
			</div><!-- /.tabpanel #eqlogictab-->

			<!-- Programmes de climatisation enregistrés dans la voiture -->
			<div role="tabpanel" class="tab-pane" id="climatetab">
				<style>
					#climatetab .epSlot { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; padding: 10px 0; border-bottom: 1px solid rgba(128, 128, 128, .3); }
					#climatetab .epSlot b { width: 95px; }
					#climatetab .epSlot label { margin: 0; font-weight: normal; }
					#climatetab .epSlot input[type=time] { width: 120px; }
					#climatetab .epDays { display: flex; gap: 4px; }
					#climatetab .epDays button { min-width: 40px; padding: 6px 4px; border: 1px solid rgba(128, 128, 128, .5); border-radius: 6px; background: transparent; color: inherit; }
					#climatetab .epDays button[aria-pressed=true] { border-color: #257de0; background: #257de0; color: #fff; }
					#climatetab .epActions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 14px 0; }
				</style>
				<div class="help-block">{{L'habitacle est prêt à l'heure choisie : réglez l'heure où vous montez dans la voiture. La climatisation démarre environ 45 minutes avant si elle est branchée, 20 minutes sinon. La voiture garde quatre programmes.}}</div>
				<div id="div_epeugeotPrograms"></div>
				<div class="epActions">
					<a class="btn btn-success" id="bt_epeugeotProgramsSend" style="display:none;"><i class="fas fa-paper-plane"></i> {{Envoyer au véhicule}}</a>
					<a class="btn btn-default" id="bt_epeugeotProgramsRead"><i class="fas fa-sync"></i> {{Relire les programmes}}</a>
				</div>
				<div id="div_epeugeotProgramsState" role="status"></div>
			</div><!-- /.tabpanel #climatetab-->

			<!-- Onglet des commandes de l'équipement -->
			<div role="tabpanel" class="tab-pane" id="commandtab">
				<div class="help-block">{{Une info donne une valeur, une action envoie un ordre. 1 veut dire oui, 0 veut dire non. L'explication de chaque commande est sous son nom, même si vous l'avez renommée.}}</div>
				<style>
					#ul_epeugeotThemes { margin-bottom: 10px; }
					#ul_epeugeotThemes small { opacity: .7; }
					#table_cmd.epOneTheme .epTheme { display: none; }
				</style>
				<ul class="nav nav-tabs" id="ul_epeugeotThemes" role="tablist"></ul>
				<div class="table-responsive">
					<table id="table_cmd" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
								<th class="hidden-xs epTheme" style="min-width:110px;width:130px;">{{Thème}}</th>
								<th style="min-width:200px;width:350px;">{{Nom}}</th>
								<th>{{Type}}</th>
								<th style="min-width:260px;">{{Options}}</th>
								<th>{{Etat}}</th>
								<th style="min-width:80px;width:200px;">{{Actions}}</th>
							</tr>
						</thead>
						<tbody>
						</tbody>
					</table>
				</div>
			</div><!-- /.tabpanel #commandtab-->

		</div><!-- /.tab-content -->
	</div><!-- /.eqLogic -->
</div><!-- /.row row-overflow -->

<!-- Inclusion du fichier javascript du plugin (dossier, nom_du_fichier, extension_du_fichier, id_du_plugin) -->
<?php include_file('desktop', 'epeugeot', 'js', 'epeugeot'); ?>
<!-- Inclusion du fichier javascript du core - NE PAS MODIFIER NI SUPPRIMER -->
<?php include_file('core', 'plugin.template', 'js'); ?>
