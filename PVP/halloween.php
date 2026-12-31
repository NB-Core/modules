<?php

// 1.1: retain eligible zero-DK/zero-PvP targets, including pumpkin holders.

function halloween_getmoduleinfo(){
	$info = array(
		"name"=>"`qHallo`Qween `~Surprise`0 (timelocked)",
		"version"=>"1.2",
		"author"=>"`2Oliver Brendel",
		"category"=>"Holidays|Halloween",
		"settings" =>
		array(
			"Settings,title",
			"start"=>"Start Date MM-DD,string|10-29",
			"end"=>"End Date MM-DD,string|11-02",
			),
		"requires"=>array(
			"datemanager"=>"1.0|By Oliver Brendel",
		),
		"download"=>"",

	);
	return $info;
}

function halloween_install(){
	module_addhook("pvpmodifytargets");
	module_addhook("pvpadjust");
	module_addhook("newday");
	module_addhook("findloot-categories");
	module_addhook("adminpvp-allow-execution");
	module_addhook("pvpbalance-allow-execution");
	module_addhook_priority("village-desc", 75);
	return true;
}

function halloween_uninstall(){
	return true;
}

function halloween_dohook($hookname,$args){
	global $session;

	// Check if the date is in the range
	require_once("modules/datemanager.php");
	$start = get_module_setting("start");
	$end = get_module_setting("end");
	$check=datemanager_datecheck($start,$end,0);

	//check for activation date
	if ($check!=1) return $args;

	switch ($hookname) {
		case "village-desc":
			static $countdownShown = false;

			if ($countdownShown) {
				break;
			}

			$countdownShown = true;

			$leniency = (int) get_module_setting("leniency");
			$remaining = datemanager_get_time_remaining($start, $end, $leniency);

			if ($remaining === null) {
				break;
			}

			$countdown = datemanager_format_countdown($remaining);
			$message = sprintf_translate("`qThe `vHalloween`q festivities conclude in %s.`0", $countdown);
			output_notl("`n%s`n", $message);
			break;
		case "adminpvp-allow-execution":
		case "pvpbalance-allow-execution":
			$args['continue'] = false;
			return $args;
		case "newday":
			if ($session['user']['playerfights']<30) {
				$session['user']['playerfights']=30;
			}
			break;
		case "findloot-categories":
			$args['categories'].=",Halloween";
			return $args;
			break;
		case "pvpmodifytargets":
			$id=$session['user']['acctid'];
			$loc=isset($args[0]['location'])?$args[0]['location']:"";
			$last = date("Y-m-d H:i:s",
					strtotime("-".getsetting("LOGINTIMEOUT", 900)." sec"));
			
			$sql = "SELECT acctid, name, alive, location, sex, level, laston, " .
				"loggedin, login, pvpflag, clanshort, clanrank, dragonkills, " .
				db_prefix("accounts") . ".clanid FROM " .
				db_prefix("accounts") . " LEFT JOIN " .
				db_prefix("clans") . " ON " . db_prefix("clans") . ".clanid=" .
				db_prefix("accounts") . ".clanid WHERE (locked=0) " . 
				"AND (slaydragon=0) AND " .
				// Match the core's immunity rule: age/experience can also end protection.
				"(dragonkills>0 OR pk>0 OR age>:days OR experience>:exp) " .
			// no regrets
			//	"AND (alive=1) " .
	//			"AND (laston<'$last' OR loggedin=0) AND (acctid<>$id) " . 
				"ORDER BY location, level DESC, " .
				"experience DESC, dragonkills DESC";
			$result = \Lotgd\MySQL\Database::getDoctrineConnection()->executeQuery(
				$sql,
				[
					'days' => (int) getsetting('pvpimmunity', 5),
					'exp' => (int) getsetting('pvpminexp', 1500),
				],
				[
					'days' => \Doctrine\DBAL\ParameterType::INTEGER,
					'exp' => \Doctrine\DBAL\ParameterType::INTEGER,
				]
			);
			$pvp = array();
			while($row = db_fetch_assoc($result)) {
				$row['pvpflag']=0;
				$row['anylocation']=1;
				$pvp[] = $row;
			}
			$args=$pvp;
			break;
		case "pvpadjust":
			if (e_rand(0,9)==7) { //pumpkin massacre, check pvpsupport and pvplist for locationblockers as well as pvplist for "cannot reach"
				$row=$args;
				$sql = "UPDATE " . db_prefix("accounts") . " SET pvpflag='".DATETIME_DATEMIN."' WHERE acctid={$row['acctid']}";
				db_query($sql);
				$row['creaturelevel']=$session['user']['level'];
				$row['acctid']=0; //no player: the original one lives, and nobody else pays or earns
				$row['creaturehealth']=round($session['user']['hitpoints']*e_rand(100,200)/100,0);
				$row['creatureattack']=round($session['user']['attack']*e_rand(75,200)/100,0);
				$row['creaturedefense']=$session['user']['defense'];
				$row['race']=translate_inline("Halloween Monster");
				output("`c`b`i`qH`Qa`qpp`Q`qy`Q `vHa`tll`vo`qween`0`b`c`i`n`n");
				output("`\$ OH NO! This is not %s`0! You are being deceived by an unbelievable monster lurking in the darkest nights!`n`n",$row['creaturename']);
				switch(e_rand(0,9)) {
					case 0:
						$row['creaturename']=translate_inline("`!Freddy Kruger");
						$row['creatureweapon']=translate_inline("Razorsharp Claws");
						break;
					case 1:
						$row['creaturename']=translate_inline("`qPump`Qkin `4Man");
						$row['creatureweapon']=translate_inline("Neither Sweets nor Sour Stuff");
						break;
					case 2:
						$row['creaturename']=translate_inline("`~Dead`4inside");
						$row['creatureweapon']=translate_inline("`~Instant`4kill");
						break;
					case 3:
						$row['creaturename']=translate_inline("`vHa`tll`vo`qween Whopper from Hell");
						$row['creatureweapon']=translate_inline("`3Calories");
						break;
					case 4:
						$row['creaturename']=translate_inline("`~Wicked `5Witch");
						$row['creatureweapon']=translate_inline("`lNasty `gBroom");
						break;
					case 5:
						$row['creaturename']=translate_inline("`vHa`tll`vo`qween `@B`2o`@r`2g");
						$row['creatureweapon']=translate_inline("`lSweets`2! `2Resistance`g is futile`2!");
						break;
					case 6:
						$row['creaturename']=translate_inline("`qLone `QPump`qkin");
						$row['creatureweapon']=translate_inline("`7Lone`6liness `5At Home");
						break;
					case 7:
						$row['creaturename']=translate_inline("`vSpirit of `vHa`tll`vo`qween");
						$row['creatureweapon']=translate_inline("`tUnbelievable `)H`~o`)rr`~o`)r");
						break;
					case 8:
						$row['creaturename']=translate_inline("`\$Naruto `tIn A Leotard");
						$row['creatureweapon']=translate_inline("`\$Kyuubi Power");
						break;
					case 9:
						$row['creaturename']=translate_inline("`%Sakura `tIn A Leotard");
						$row['creatureweapon']=translate_inline("`1Monstrous `!Punch `qIn `QThe `\$Gut");
						break;
					}
					$args=$row;
				}
		}
	return $args;
}

function halloween_run(){
}


?>
