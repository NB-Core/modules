<?php

use Doctrine\DBAL\ParameterType;
use Lotgd\MySQL\Database;
use Lotgd\Security\Csrf;

// translator ready
// addnews ready
// mail ready
/*
Details:
 * This is a module that allows you to edit clans
 * There are no settings or preferences to set
 * The link will be shown in the Grotto if you can edit users
 * Clans can be created, deleted, and modified
 * You can set Clan Prefrences as you can with mounts and drinks
Version Log:
 v1.1:
 o Bugfixed Confirm link
 v1.2:
 o Bugfixed search to work with logins not name
*/

require_once("lib/nltoappon.php");
require_once("lib/commentary.php");
require_once("lib/systemmail.php");
require_once("lib/sanitize.php");
require_once("lib/http.php");
require_once("lib/superusernav.php");
require_once("lib/showform.php");

function claneditor_getmoduleinfo(){
	$info = array(
		"name"=>"Clan Editor",
		"version"=>"1.2",
		"author"=>"<a href='http://cortalux.tczhost.net' class='colLtGreen'>CortalUX</a>",
		"category"=>"Administrative",
		"download"=>"core_module",
	);
	return $info;
}

function claneditor_install() {
	module_addhook("superuser");
	return true;
}

function claneditor_uninstall() {
	return true;
}

function claneditor_dohook($hookname,$args) {
	global $session;
	switch ($hookname) {
	case "superuser":
		if ($session['user']['superuser'] & SU_EDIT_USERS) {
			addnav("Editors");
			addnav("Clan Editor","runmodule.php?module=claneditor&admin=true");
		}
		break;
	}
	return $args;
}

/**
 * Whether the request is the posted delete confirmation with a valid token.
 * Lotgd\Security\Csrf came with the core of September 2026; an older core gets the POST check alone.
 */
function claneditor_validpost(){
	if (!class_exists(Csrf::class)) {
		return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	}
	return Csrf::validatePostRequest("module:claneditor");
}

/**
 * The hidden token field for this editor's forms; empty on a core without Lotgd\Security\Csrf.
 */
function claneditor_tokenfield(){
	return class_exists(Csrf::class) ? Csrf::hiddenField("module:claneditor") : "";
}

/**
 * An inline POST button for a membership change, carrying the module's CSRF token.
 */
function claneditor_actionbutton($url, $label, $confirm = ""){
	addnav("", $url);
	$onsubmit = $confirm > "" ? " onSubmit='return confirm(".htmlspecialchars(json_encode($confirm), ENT_QUOTES).");'" : "";
	return "<form action='$url' method='post' style='display:inline'$onsubmit>"
		.claneditor_tokenfield()
		."<input type='submit' class='button' value='".htmlspecialchars($label, ENT_QUOTES)."'></form>";
}

/**
 * Look up the display name of a clan MoTD/description author.
 *
 * @param \Doctrine\DBAL\Connection $conn
 * @param string $accountsTable
 * @param mixed $acctid
 * @return mixed name or null when the account does not exist
 */
function claneditor_authorname($conn, $accountsTable, $acctid){
	$row = $conn->fetchAssociative(
		"SELECT name FROM {$accountsTable} WHERE acctid = :acctid",
		['acctid' => (int)$acctid],
		['acctid' => ParameterType::INTEGER]
	);
	return $row === false ? null : $row['name'];
}

function claneditor_run(){
	global $session;
	// The Grotto link is only offered to SU_EDIT_USERS; enforce the same here.
	check_su_access(SU_EDIT_USERS);
	tlschema("claneditor");
	$dt = httpget("dt");
	$op = httpget('op');
	$conn = Database::getDoctrineConnection();
	$clansTable = Database::prefix("clans");
	$accountsTable = Database::prefix("accounts");
	if ($dt!="") {
		$claninfo = $conn->executeQuery(
			"SELECT * FROM {$clansTable} WHERE clanid = :clanid",
			['clanid' => (int)$dt],
			['clanid' => ParameterType::INTEGER]
		)->fetchAssociative();
		if ($claninfo === false) {
			$op = "";
		}
	}
	addcommentary();
$ranks = array(CLAN_APPLICANT=>"`!Applicant`0",CLAN_MEMBER=>"`#Member`0",CLAN_OFFICER=>"`^Officer`0",CLAN_LEADER=>"`&Leader`0");
$args = modulehook("clanranks", array("ranks"=>$ranks, "clanid"=>$dt));
array_push($args['ranks'],"`\$Founder");
$ranks = translate_inline($args['ranks']);

	superusernav();
	addnav("Clans");
	addnav("List Clans","runmodule.php?module=claneditor&op=list");
	addnav("Create a New Clan","runmodule.php?module=claneditor&op=new");
	if ($op==""||$op=="list"){
		page_header("Clan Listing");
		rawoutput("<table border='0' padding='0'><tr><td>");
		$sql = "SELECT MAX(" . db_prefix("clans") . ".clanid) AS clanid, MAX(clanname) AS clanname,count(" . db_prefix("accounts") . ".acctid) AS c FROM " . db_prefix("clans") . " LEFT JOIN " . db_prefix("accounts") . " ON " . db_prefix("clans") . ".clanid=" . db_prefix("accounts") . ".clanid AND clanrank>".CLAN_APPLICANT." GROUP BY " . db_prefix("clans") . ".clanid ORDER BY c DESC";
		$clanrows = $conn->fetchAllAssociative($sql);
		if (count($clanrows)>0){
			output("`%Karissa`7 steps in as if by magic, listing the clans for you.`n");
			output("`@`bList of Clans:`b`0`n`n");
			$v = 0;
			$memb_n = translate_inline("(%s members)");
			$memb_1 = translate_inline("(%s member)");
			rawoutput('<table cellspacing="0" cellpadding="2" align="left">');
			output_notl("<tr class='trhead'><td>%s</td><td>%s</td></tr>",translate_inline("`b`&Name of Clan`b"),translate_inline("`&`iNumber of Members`i"),true);
			for ($i=0;$i<count($clanrows);$i++){
				$row = $clanrows[$i];
				if ($row['c']==0){
					$conn->executeStatement(
						"DELETE FROM {$clansTable} WHERE clanid = :clanid",
						['clanid' => (int)$row['clanid']],
						['clanid' => ParameterType::INTEGER]
					);
				}else{
					rawoutput('<tr class="' . ($v%2?"trlight":"trdark").'"><td>', true);
					if ($row['c'] == 1) {
						$memb = sprintf($memb_1, $row['c']);
					} else {
						$memb = sprintf($memb_n, $row['c']);
					}
					output_notl("&#149; <a href='runmodule.php?module=claneditor&op=mview&dt=%s'>%s</a></td><td>%s`n",
							$row['clanid'],
							full_sanitize(htmlentities($row['clanname'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))),	$memb, true);
					rawoutput('</td></tr>');
					addnav("","runmodule.php?module=claneditor&op=mview&dt={$row['clanid']}");
					$v++;
				}
			}
			rawoutput("</table>", true);
		}else{
			output("`7There are no clans in the database.`n`c");
		}
		rawoutput("</td></tr><tr><td>");
		output_notl("<br>[<a href='runmodule.php?module=claneditor&op=new'>%s</a>]",translate_inline("Create a New Clan"),true);
		addnav("","runmodule.php?module=claneditor&op=new");
		rawoutput("</td></tr></table>");
		page_footer();
	}elseif ($op=="new"){
		page_header("Clan Creation");
		$apply = httpget('apply');
		if ($apply==1){
			$id = httpget("id");
			$ocn = httppost('clanname');
			$ocs = httppost('clanshort');
			$clanname = stripslashes($ocn);
			$clanname = full_sanitize($clanname);
			$clanname = preg_replace("'[^[:alpha:] \\'-]'","",$clanname);
			$clanname = addslashes($clanname);
			httppostset('clanname', $clanname);
			$clanshort = full_sanitize($ocs);
			$clanshort = preg_replace("'[^[:alpha:]]'","",$clanshort);
			httppostset('clanshort', $clanshort);
			// $clanname carries the legacy addslashes() escaping (used for the
			// comparisons below), so bind the unescaped value.
			$rows = $conn->executeQuery(
				"SELECT * FROM {$clansTable} WHERE clanname = :clanname",
				['clanname' => stripslashes($clanname)],
				['clanname' => ParameterType::STRING]
			)->fetchAllAssociative();
			$e = translate_inline("`%Karissa`7 hands you a form to start a clan.");
			$e1 = translate_inline("`%Karissa`7 looks over your form but informs you that your clan name must consist only of letters, spaces, apostrophes, or dashes.  Also, your short name can consist only of letters. She hands you a blank form.");
			$e2 = translate_inline("`%Karissa`7 looks over your form but informs you that you must have at least 5 and no more than 50 characters in your clan's name (and they must consist only of letters, spaces, apostrophes, or dashes), then hands you a blank form.");
			$e3 = translate_inline("`%Karissa`7 looks over your form but informs you that you must have at least 2 and no more than 5 characters in your clan's short name (and they must all be letters), then hands you a blank form.");
			$e4 = translate_inline("`%Karissa`7 looks over your form but informs you that the clan name %s is already taken, and hands you a blank form.");
			$e5 = translate_inline("`%Karissa`7 looks over your form but informs you that the short name %s is already taken, and hands you a blank form.");
			if ($ocs==""&&$ocn==""&&!httppostisset('clanname')&&!httppostisset('clanshort')) {
				output_notl($e);
				clanform();
			}elseif (!claneditor_validpost()) {
				// Only the posted form with its token creates a clan.
				output_notl($e);
				clanform();
			}elseif ($clanname!=$ocn || $clanshort!=$ocs){
				output_notl($e1);
				clanform();
			}elseif (strlen($clanname)<5 || strlen($clanname)>50){
				output_notl($e2);
				clanform();
			}elseif (strlen($clanshort)<2 || strlen($clanshort)>5){
				output_notl($e3);
				clanform();
			}elseif (count($rows)>0){
				output_notl($e4,stripslashes($clanname));
				clanform();
			}else{
				$rows = $conn->executeQuery(
					"SELECT * FROM {$clansTable} WHERE clanshort = :clanshort",
					['clanshort' => $clanshort],
					['clanshort' => ParameterType::STRING]
				)->fetchAllAssociative();
				if (count($rows)>0){
					output_notl($e5,stripslashes($clanshort));
					clanform();
				}else{
					$conn->executeStatement(
						"INSERT INTO {$clansTable} (clanname,clanshort) VALUES (:clanname,:clanshort)",
						['clanname' => stripslashes($clanname), 'clanshort' => $clanshort],
						['clanname' => ParameterType::STRING, 'clanshort' => ParameterType::STRING]
					);
					$clid = $conn->lastInsertId();
					$conn->executeStatement(
						"UPDATE {$accountsTable} SET clanid = :clanid,clanrank='".CLAN_LEADER."' WHERE acctid = :acctid",
						['clanid' => (int)$clid, 'acctid' => (int)$id],
						['clanid' => ParameterType::INTEGER, 'acctid' => ParameterType::INTEGER]
					);
					$subj = "New Clan!";
					$msg = array("%s`0`^ has made you a new clan!",$session['user']['name']);
					systemmail($id,$subj,$msg);
					output("`%Karissa`7 looks over your form, and finding that everything seems to be in order, she takes your fees, stamps the form \"`\$APPROVED`7\" and files it in a drawer.`n`n");
					output("Congratulations, you've created a new clan named %s!",stripslashes($clanname));
				}
			}
		}elseif($apply==0){
			clanuserform();
		}else{
			output("`7You teleport to the Clan Hall...");
			output("`7You approach `%Karissa`7 and mention that you would like to start a new clan.");
			output("She tells you that there are three requirements to starting a clan.");
			output("First, you have to decide on a full name for your clan.");
			output("Second, you have to decide on an abbreviation for your clan.");
			output("Third you have to decide on the person that should run the clan.");
			$e = translate_inline("`n`n\"`5If you're ok with these three requirements, please fill out the following form,`7\" she says, handing you a sheet of paper.");
			output_notl($e);
			clanuserform();
		}
	}else{
		if ($op!="deleteclan") {
			page_header("The Clan of %s", full_sanitize($claninfo['clanname']));
			output("`n`c`^`bThe Clan of %s`b`c`n`n", full_sanitize($claninfo['clanname']));
		} else {
			page_header("Clan Deletion");
		}
		if ($op=="mview"){
			$motdauthname = claneditor_authorname($conn, $accountsTable, $claninfo['motdauthor']);
			$descauthname = claneditor_authorname($conn, $accountsTable, $claninfo['descauthor']);
			output("`&`bCurrent MoTD:`b `#by %s`2`n",$motdauthname);
			output_notl(nltoappon($claninfo['clanmotd'])."`n`n");
			$count=false;
			$offset=0;
			while (false!==strpos($claninfo['clanmotd'],"`c",$offset)) {
		
				$offset=strpos($claninfo['clanmotd'],"`c",$offset)+1;
				$count=!$count;
			}
			if ($count) output_notl("`c");
			$count=false;
			$offset=0;
			while (false!==strpos($claninfo['clanmotd'],"`b",$offset)) {
		
				$offset=strpos($claninfo['clanmotd'],"`b",$offset)+1;
				$count=!$count;
			}
			if ($count) output_notl("`b");	
			
			commentdisplay("", "clan-{$claninfo['clanid']}","Speak into their Clan",25,"projects");
			output_notl("`n`n");
			modulehook("collapse{", array("name"=>"collapsedesc"));
			output("`&`bCurrent Description:`b `#by %s`2`n",$descauthname);
			output_notl(nltoappon($claninfo['clandesc'])."`n");
			$count=false;
			$offset=0;
			while (false!==strpos($claninfo['clandesc'],"`c",$offset)) {
		
				$offset=strpos($claninfo['clandesc'],"`c",$offset)+1;
				$count=!$count;
			}
			if ($count) output_notl("`c");
			$count=false;
			$offset=0;
			while (false!==strpos($claninfo['clandesc'],"`b",$offset)) {
		
				$offset=strpos($claninfo['clandesc'],"`b",$offset)+1;
				$count=!$count;
			}
			if ($count) output_notl("`b");			
			modulehook("}collapse");
			$memberstats = $conn->fetchAllAssociative(
				"SELECT count(acctid) AS c, clanrank FROM {$accountsTable} WHERE clanid = :clanid GROUP BY clanrank ORDER BY clanrank DESC",
				['clanid' => (int)$claninfo['clanid']],
				['clanid' => ParameterType::INTEGER]
			);
			// begin collapse
			modulehook("collapse{", array("name"=>"clanmemberdet"));
			output("`n`bMembership Details:`b`n");
			$leaders = 0;
			foreach ($memberstats as $row){
				output_notl($ranks[$row['clanrank']].": ".$row['c']."`n");
				if ($row['clanrank']>=CLAN_LEADER) $leaders = $row['c'];
			}
			output("`n");
			$noleader = translate_inline("`^There is currently no leader!  Promoting %s`^ to leader as they are the highest ranking member (or oldest member in the event of a tie).`n`n");
			if ($leaders==0){
				//There's no leader here, probably because the leader's account
				//expired.
				$row = $conn->executeQuery(
					"SELECT name,acctid,clanrank FROM {$accountsTable} WHERE clanid = :clanid ORDER BY clanrank DESC, clanjoindate",
					['clanid' => (int)$dt],
					['clanid' => ParameterType::INTEGER]
				)->fetchAssociative();
				$conn->executeStatement(
					"UPDATE {$accountsTable} SET clanrank = :rank WHERE acctid = :acctid",
					['rank' => (int)CLAN_LEADER, 'acctid' => (int)$row['acctid']],
					['rank' => ParameterType::INTEGER, 'acctid' => ParameterType::INTEGER]
				);
				output_notl($noleader,$row['name']);
			}
			// end collapse
			modulehook("}collapse");
		}elseif ($op=="deleteclan"){
			// Deleting needs the confirmation form's POST and token; a bare link only shows the confirmation.
			if (httpget("sop")=="yes" && claneditor_validpost()) {
				//notify users of the deletion of the clan
				$rows = $conn->executeQuery(
					"SELECT acctid FROM {$accountsTable} WHERE clanid = :clanid",
					['clanid' => (int)$dt],
					['clanid' => ParameterType::INTEGER]
				)->fetchAllAssociative();
				$subj = array("Deletion of %s",$claninfo['clanname']);
				$msg = array("The clan you were in, %s, has closed its doors.\nSorry for any inconvenience.",$claninfo['clanname']);
				foreach ($rows as $row){
					systemmail($row['acctid'],$subj,$msg);
				}
				//change the clan if a user is in this clan
				$conn->executeStatement(
					"UPDATE {$accountsTable} SET clanid=0,clanrank=".CLAN_APPLICANT.",clanjoindate='".DATETIME_DATEMIN."' WHERE clanid = :clanid",
					['clanid' => (int)$dt],
					['clanid' => ParameterType::INTEGER]
				);
				//change the current users clan if this user was in that clan
				if ($session['user']['clanid']==$dt) {
					$session['user']['clanid']=0;
					$session['user']['clanrank']=CLAN_APPLICANT;
					$session['user']['clanjoindate']=DATETIME_DATEMIN;
				}
				//drop the clan.
				$conn->executeStatement(
					"DELETE FROM {$clansTable} WHERE clanid = :clanid",
					['clanid' => (int)$dt],
					['clanid' => ParameterType::INTEGER]
				);
				module_delete_objprefs('clans', $dt);
				$op = "";
				httpset("op", "");
				unset($claninfo);
				$dt = "";
				output("That clan has been wiped.`n");
				output("`@Users within the clan have been notified.");
			} else {
				output("`%`c`bAre you SURE you want to delete this clan?`b`c`n");
				$dc = translate_inline("Delete this clan? Are you sure!");
				$deleteurl = "runmodule.php?module=claneditor&op=deleteclan&sop=yes&dt=".(int)$dt;
				rawoutput("<form action='$deleteurl' method='post' onSubmit='return confirm(".htmlspecialchars(json_encode($dc), ENT_QUOTES).");'>"
					.claneditor_tokenfield()
					."<input type='submit' class='button' value='".htmlspecialchars($dc, ENT_QUOTES)."'></form>");
				addnav("",$deleteurl);
			}
		}elseif ($op=="editmodule"||$op=="editmodulesave"){
			$mdule = httpget("mdule");
			if ($op=="editmodulesave" && claneditor_validpost()) {
				// Save module prefs; the token is not one of them.
				$post = httpallpost();
				if (class_exists(Csrf::class)) $post = Csrf::stripFrom($post);
				foreach($post as $key=>$val) {
					set_module_objpref("clans", $dt, $key, $val, $mdule);
				}
				output("`^Saved!`0`n");
			}
			rawoutput("<form action='runmodule.php?module=claneditor&op=editmodulesave&dt=$dt&mdule=$mdule' method='POST'>".claneditor_tokenfield());
			module_objpref_edit("clans", $mdule, $dt);
			rawoutput("</form>");
			addnav("","runmodule.php?module=claneditor&op=editmodulesave&dt=$dt&mdule=$mdule");
		}elseif ($op=="updinfo"){
			page_header("Update Clan Information");
			// Changes are saved only from the posted form with its token; anything else just shows the form.
			$posted = claneditor_validpost();
			$clanmotd = substr(httppost('clanmotd'), 0, 4096);
			if ($posted && httppostisset('clanmotd') && $clanmotd!=$claninfo['clanmotd']){
				if ($clanmotd=="") {
					$mauthor=0;
				} else {
					$mauthor=$session['user']['acctid'];
				}
				// httppost() values carry legacy addslashes() escaping; bind the unescaped text.
				$conn->executeStatement(
					"UPDATE {$clansTable} SET clanmotd = :clanmotd,motdauthor = :motdauthor WHERE clanid = :clanid",
					['clanmotd' => stripslashes($clanmotd), 'motdauthor' => (int)$mauthor, 'clanid' => (int)$claninfo['clanid']],
					['clanmotd' => ParameterType::STRING, 'motdauthor' => ParameterType::INTEGER, 'clanid' => ParameterType::INTEGER]
				);
				invalidatedatacache("clandata-{$claninfo['clanid']}");
				$claninfo['clanmotd']=stripslashes($clanmotd);
				output("Updating MoTD`n");
				$claninfo['motdauthor']=$mauthor;
			}
			$clandesc = httppost('clandesc');
			if ($posted && httppostisset('clandesc') && $clandesc!=$claninfo['clandesc']){
				if ($clandesc=="") {
					$claninfo['descauthor']=0;
					$dauthor=0;
				} else {
					$dauthor=$session['user']['acctid'];
				}
				$conn->executeStatement(
					"UPDATE {$clansTable} SET clandesc = :clandesc,descauthor = :descauthor WHERE clanid = :clanid",
					['clandesc' => substr(stripslashes($clandesc),0,4096), 'descauthor' => (int)$dauthor, 'clanid' => (int)$claninfo['clanid']],
					['clandesc' => ParameterType::STRING, 'descauthor' => ParameterType::INTEGER, 'clanid' => ParameterType::INTEGER]
				);
				invalidatedatacache("clandata-{$claninfo['clanid']}");
				output("Updating description`n");
				$claninfo['clandesc']=stripslashes($clandesc);
				$claninfo['descauthor']=$session['user']['acctid'];
			}
			$customsay = httppost('customsay');
			if ($posted && httppostisset('customsay') && $customsay!=$claninfo['customsay']){
				$conn->executeStatement(
					"UPDATE {$clansTable} SET customsay = :customsay WHERE clanid = :clanid",
					['customsay' => stripslashes($customsay), 'clanid' => (int)$claninfo['clanid']],
					['customsay' => ParameterType::STRING, 'clanid' => ParameterType::INTEGER]
				);
				invalidatedatacache("clandata-{$claninfo['clanid']}");
				output("Updating custom say line`n");
				$claninfo['customsay']=stripslashes($customsay);
			}
			$clanname = httppost('clanname');
			if ($clanname) $clanname = full_sanitize($clanname);
			$clanshort = httppost('clanshort');
			if ($clanshort) $clanshort = full_sanitize($clanshort);
			if ($posted && httppostisset('clanname') && $clanname!=$claninfo['clanname']){
				output("Updating the clan name`n");
				$conn->executeStatement(
					"UPDATE {$clansTable} SET clanname = :clanname WHERE clanid = :clanid",
					['clanname' => stripslashes($clanname), 'clanid' => (int)$claninfo['clanid']],
					['clanname' => ParameterType::STRING, 'clanid' => ParameterType::INTEGER]
				);
				invalidatedatacache("clandata-{$claninfo['clanid']}");
				$claninfo['clanname']=$clanname;
			}
			if ($posted && httppostisset('clanshort') && $clanshort!=$claninfo['clanshort']){
				output("Updating the short clan name`n");
				$conn->executeStatement(
					"UPDATE {$clansTable} SET clanshort = :clanshort WHERE clanid = :clanid",
					['clanshort' => stripslashes($clanshort), 'clanid' => (int)$claninfo['clanid']],
					['clanshort' => ParameterType::STRING, 'clanid' => ParameterType::INTEGER]
				);
				invalidatedatacache("clandata-{$claninfo['clanid']}");
				$claninfo['clanshort']=$clanshort;
			}
			$motdauthname = claneditor_authorname($conn, $accountsTable, $claninfo['motdauthor']);
			$descauthname = claneditor_authorname($conn, $accountsTable, $claninfo['descauthor']);
			output("`&`bCurrent MoTD:`b `#by %s`2`n",$motdauthname);
			output_notl(nltoappon($claninfo['clanmotd'])."`n");
			output("`&`bCurrent Description:`b `#by %s`2`n",$descauthname);
			output_notl(nltoappon($claninfo['clandesc'])."`n");
			rawoutput("<form action='runmodule.php?module=claneditor&op=updinfo&dt=$dt' method='POST'>".claneditor_tokenfield());
			addnav("","runmodule.php?module=claneditor&op=updinfo&dt=$dt");
			output("`&`bMoTD:`b `7(4096 chars)`n");
			rawoutput("<textarea name='clanmotd' cols='50' rows='10'>".htmlentities($claninfo['clanmotd'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."</textarea><br>");
			output("`bRenaming:`b`n");
			output("`iLong Name:`i ");
			rawoutput("<input name='clanname' value=\"".htmlentities($claninfo['clanname'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" maxlength=50 size=50>");
			output("`n`iShort Name:`i ");
			rawoutput("<input name='clanshort' value=\"".htmlentities($claninfo['clanshort'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" maxlength=5 size=5>");
			output_notl("`n");
			output("`n`&`bDescription:`b `7(4096 chars)`n");
			if ($posted && httppost('block')>""){
				$blockdesc = translate_inline("Description blocked for inappropriate usage.");
				output("Blocking public description`n");
				$conn->executeStatement(
					"UPDATE {$clansTable} SET descauthor=4294967295, clandesc = :clandesc where clanid = :clanid",
					['clandesc' => $blockdesc, 'clanid' => (int)$claninfo['clanid']],
					['clandesc' => ParameterType::STRING, 'clanid' => ParameterType::INTEGER]
				);
				invalidatedatacache("clandata-".$claninfo['clanid']."");
				$claninfo['blockdesc']="";
				$claninfo['descauthor']=4294967295;
			}elseif ($posted && httppost('unblock')>""){
				output("Unblocking public description`n");
				$conn->executeStatement(
					"UPDATE {$clansTable} SET descauthor=0, clandesc='' where clanid = :clanid",
					['clanid' => (int)$claninfo['clanid']],
					['clanid' => ParameterType::INTEGER]
				);
				invalidatedatacache("clandata-".$claninfo['clanid']."");
				$claninfo['clandesc']="";
				$claninfo['descauthor']=0;
			}
			$blocked = translate_inline("The clan has been blocked from posting a description.`n");
			if ($claninfo['descauthor']==4294967295){
				output_notl("`b`%".$blocked."`b");
			}
			rawoutput("<textarea name='clandesc' cols='50' rows='10'>".htmlentities($claninfo['clandesc'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."</textarea><br>");
			output("`n`&`bCustom Talk Line`b `7(blank means \"says\" -- 15 chars max)`n");
			rawoutput("<input name='customsay' value=\"".htmlentities($claninfo['customsay'], ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\" maxlength=\"15\"><br/>");
			$save = translate_inline("Save");
			rawoutput("<input type='submit' class='button' value=\"$save\">");
			$snu = htmlentities(translate_inline("Save & Unblock public description"), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
			$snb = htmlentities(translate_inline("Save & Block public description"), ENT_COMPAT, getsetting("charset", "ISO-8859-1"));
			if ($claninfo['descauthor']=="4294967295")
				rawoutput("<input type='submit' name='unblock' value=\"$snu\" class='button'>");
			else
			rawoutput("<input type='submit' name='block' value=\"$snb\" class='button'>");
			rawoutput("</form>");
		}elseif ($op=="membership"){
			output("This is the clans current membership:`n");
			// Rank changes and removals need a posted button with the token; a bare link only lists the members.
			$posted = claneditor_validpost();
			$setrank = httpget('setrank');
			$who = httpget('who');
			if ($setrank>"" && $posted){
				// httpget() values carry legacy addslashes() escaping; bind the unescaped login.
				$conn->executeStatement(
					"UPDATE {$accountsTable} SET clanrank = :clanrank WHERE login = :login AND clanid = :clanid",
					['clanrank' => (int)$setrank, 'login' => stripslashes($who), 'clanid' => (int)$claninfo['clanid']],
					['clanrank' => ParameterType::INTEGER, 'login' => ParameterType::STRING, 'clanid' => ParameterType::INTEGER]
				);
			}
			$remove = httpget('remove');
			if ($remove>"" && $posted){
				$conn->executeStatement(
					// Staff with SU_EDIT_USERS may remove any member of the clan being edited; their own clan rank does not matter.
					"UPDATE {$accountsTable} SET clanrank=".CLAN_APPLICANT.",clanid=0,clanjoindate='".DATETIME_DATEMIN."' WHERE login = :login AND clanid = :clanid",
					['login' => stripslashes($remove), 'clanid' => (int)$claninfo['clanid']],
					['login' => ParameterType::STRING, 'clanid' => ParameterType::INTEGER]
				);
				//delete unread application emails from this user.
				//breaks if the applicant has had their name changed via
				//dragon kill, superuser edit, or lodge color change
				$row = $conn->executeQuery(
					"SELECT name FROM {$accountsTable} WHERE login = :login",
					['login' => stripslashes($remove)],
					['login' => ParameterType::STRING]
				)->fetchAssociative();
				$subj = serialize(array("`@Clan App: `&%s`0", $row['name'])); // as clan.php writes it
				$conn->executeStatement(
					"DELETE FROM " . Database::prefix("mail") . " WHERE msgfrom=0 AND seen=0 AND subject = :subject",
					['subject' => $subj],
					['subject' => ParameterType::STRING]
				);
			}
			$memberrows = $conn->fetchAllAssociative(
				"SELECT name,login,clanrank,laston,clanjoindate,dragonkills,level FROM {$accountsTable} WHERE clanid = :clanid ORDER BY clanrank DESC,clanjoindate",
				['clanid' => (int)$claninfo['clanid']],
				['clanid' => ParameterType::INTEGER]
			);
			rawoutput("<table border='0' cellpadding='2' cellspacing='0'>");
			$rank = translate_inline("Rank");
			$name = translate_inline("Name");
			$lev = translate_inline("Level");
			$dk = translate_inline("Dragon Kills");
			$jd = translate_inline("Join Date");
			$lo = translate_inline("Last On");
			$ops = translate_inline("Operations");
			$promote = translate_inline("Promote");
			$demote = translate_inline("Demote");
			$remove = translate_inline("Remove From The Clan");
			$confirm = translate_inline("Are you sure you wish to remove this member from the clan?");
			rawoutput("<tr class='trhead'><td>$rank</td><td>$name</td><td>$lev</td><td>$dk</td><td>$jd</td><td>$lo</td><td>$ops</td></tr>",true);
			$i=0;
			$tot = 0;
			foreach ($memberrows as $row){
				$i++;
				$tot += $row['dragonkills'];
				rawoutput("<tr class='".($i%2?"trlight":"trdark")."'>");
				rawoutput("<td>");
				output_notl($ranks[$row['clanrank']]."(".$row['clanrank'].")");
				rawoutput("</td><td>");
				$link = "bio.php?char=".rawurlencode($row['login'])."&ret=".urlencode($_SERVER['REQUEST_URI']);
				rawoutput("<a href='$link'>", true);
				addnav("",$link);
				output_notl("`&%s`0", $row['name']);
				rawoutput("</a>");
				rawoutput("</td><td align='center'>");
				output_notl("`^%s`0",$row['level']);
				rawoutput("</td><td align='center'>");
				output_notl("`\$%s`0",$row['dragonkills']);
				rawoutput("</td><td>");
				output_notl("`3%s`0",$row['clanjoindate']);
				rawoutput("</td><td>");
				output_notl("`#%s`0",reltime(strtotime($row['laston'])));
				rawoutput("</td>");
				rawoutput("<td>");
				$memberurl = "runmodule.php?module=claneditor&op=membership&dt=".(int)$dt;
				$whourl = "&who=".rawurlencode($row['login']);
				rawoutput("[ ".claneditor_actionbutton($memberurl."&setrank=".($row['clanrank']+1).$whourl, $promote)." | ");
				rawoutput(claneditor_actionbutton($memberurl."&setrank=".($row['clanrank']-1).$whourl, $demote)." | ");
				rawoutput(claneditor_actionbutton($memberurl."&remove=".rawurlencode($row['login']), $remove, $confirm)." ]");
				rawoutput("</td>");
				rawoutput("</tr>");
			}
			rawoutput("</table>");
			output("`n`n`^This clan has a total of `\$%s`^ dragon kills.",$tot);
		}
		if ($dt!=""&&isset($claninfo)) {
			addnav("Clan Options");
			addnav("Main View","runmodule.php?module=claneditor&op=mview&dt=$dt");
			addnav("Update Clan Information","runmodule.php?module=claneditor&op=updinfo&dt=$dt");
			addnav("Delete this Clan","runmodule.php?module=claneditor&op=deleteclan&dt=$dt");
			addnav("Update Members","runmodule.php?module=claneditor&op=membership&dt=$dt");
			addnav("Module Prefs");
			module_editor_navs("prefs-clans","runmodule.php?module=claneditor&op=editmodule&dt=".$claninfo['clanid']."&mdule=");
		}
	}
	page_footer();
}

function clanform(){
	$id = (int)httpget("id");
	rawoutput("<form action='runmodule.php?module=claneditor&op=new&apply=1&id=".$id."' method='POST'>".claneditor_tokenfield());
	addnav("","runmodule.php?module=claneditor&op=new&apply=1&id=".$id."");
	output("`@`b`cNew Clan Form`c`b");
	output("Clan Name: ");
	rawoutput("<input name='clanname' maxlength='50' value=\"".htmlentities(stripslashes(httppost('clanname')), ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\">");
	output("`nShort Name: ");
	rawoutput("<input name='clanshort' maxlength='5' size='5' value=\"".htmlentities(stripslashes(httppost('clanshort')), ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\">");
	output("`nNote, color codes are permitted in neither clan names nor short names.");
	output("The clan name is shown on player bios and on clan overview pages while the short name is displayed next to players' names in comment areas and such.`n");
	$apply = translate_inline("Apply");
	rawoutput("<input type='submit' class='button' value='$apply'></form>");
}

function clanuserform(){
	global $session;
	$n = httppost("n");
	rawoutput("<form action='runmodule.php?module=claneditor&op=new&apply=0' method='POST'>");
	addnav("","runmodule.php?module=claneditor&op=new&apply=0");
	if ($n!="") {
		$string="%";
		for ($x=0;$x<strlen($n);$x++){
		$string .= substr($n,$x,1)."%";
		}
		// $n carries legacy addslashes() escaping; build the LIKE pattern from the unescaped value.
		$conn = Database::getDoctrineConnection();
		$rows = $conn->executeQuery(
			"SELECT login,name,acctid FROM " . Database::prefix("accounts") . " WHERE login LIKE :login AND locked=0 AND clanid=0 ORDER BY level,login",
			['login' => '%' . stripslashes($n) . '%'],
			['login' => ParameterType::STRING]
		)->fetchAllAssociative();
		if (count($rows)!=0) {
			output("`@These users were found `^(click on a name`@):`n");
			rawoutput("<table cellpadding='3' cellspacing='0' border='0'>");
			rawoutput("<tr class='trhead'><td>Login</td><td>Name</td></tr>");
			for ($i=0;$i<count($rows);$i++){
			$row = $rows[$i];
			rawoutput("<tr class='".($i%2?"trlight":"trdark")."'><td><a href='runmodule.php?module=claneditor&op=new&apply=1&id=".$row['acctid']."'>");
			output_notl($row['login']);
			rawoutput("</a></td><td><a href='runmodule.php?module=claneditor&op=new&apply=1&id=".$row['acctid']."'>");
			output_notl($row['name']);
			rawoutput("</td></tr>");
			addnav("","runmodule.php?module=claneditor&op=new&apply=1&id=".$row['acctid']."");
			}
			rawoutput("</table>");
		} else {
			output("`@`bA user was not found with that name.`b");
		}
		output_notl("`n");
	}
	output("`^`b`cNew Clan Form`c`b");
	output("`nFirst things first, choose who should run the clan.");
	output("Name of user (cannot be in a clan): ");
	rawoutput("<input name='n' maxlength='50' value=\"".htmlentities(stripslashes(httppost('n')), ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."\">");
	$apply = translate_inline("Search");
	rawoutput("<input type='submit' class='button' value='$apply'></form>");
}
?>
