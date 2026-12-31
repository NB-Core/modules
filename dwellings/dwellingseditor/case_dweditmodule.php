<?php
	page_header("Dwelling Listing");
	$dwid = httpget("dwid");
	$dwid = ctype_digit((string) $dwid) ? (int) $dwid : 0;
	addnav("Back to Dwelling List","runmodule.php?module=dwellingseditor");
	$mdule = httpget("mdule");
	if($mdule == ""){
		output("Select a pref to edit.");
	}else{
		if (httpget('sub') == "save") {
			// Save module prefs
			$post = httpallpost();
			unset($post['form_csrf_token']); // not a preference
			foreach ($post as $key => $val) {
				set_module_objpref("dwellings", $dwid, $key, stripslashes((string) $val), $mdule);
			}
			output("`^Saved!`0`n");
		}
		$link = "runmodule.php?module=dwellingseditor&op=dweditmodule&sub=save&dwid=$dwid&mdule=$mdule";
		require_once("lib/showform.php");
		rawoutput("<form action='$link' method='POST'>");
		module_objpref_edit("dwellings", $mdule, $dwid);
		rawoutput("</form>");
		addnav("",$link);
		//code from clan editor by CortalUX
	}
 	addnav("Module Prefs");
	module_editor_navs("prefs-dwellings","runmodule.php?module=dwellingseditor&op=dweditmodule&dwid=$dwid&mdule=");
?>