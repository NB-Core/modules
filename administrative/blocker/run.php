<?php
	use Lotgd\Forms;

	global $session;
	require_once("lib/showform.php");
	$table_emails=db_prefix('blocker_emails');
	page_header("Blocker");
	$op=httpget('op');
	$subop=httpget('subop');
	$convert=(int)httpget('convert'); // == 1 if we want to convert
	// Everything that writes needs a posted form with its token; a link changes nothing.
	if ((in_array($subop,array('legacyfill','addsave','delsave'),true) || ($op=='hashconvert' && $convert==1))
		&& method_exists(Forms::class, 'postButton') && Forms::isUnverifiedRequest()) {
		output("`4Nothing was changed: please use the button on this page.`0`n`n");
		$subop='';
		$convert=0;
	}
	require_once("lib/superusernav.php");
	
	superusernav();
	addnav("Actions");
	addnav("Home","runmodule.php?module=blocker");
	addnav("Legacyfill","runmodule.php?module=blocker&op=legacyfill");
	addnav("Convert Email to Hash","runmodule.php?module=blocker&op=hashconvert");
	addnav("Add new email","runmodule.php?module=blocker&op=add");
	
	
	switch ($subop) {


		case "legacyfill":
			$emails=blocker_legacy_filltable();
			if ($emails===false) {
				output("`\$ERROR, nothing inserted probably and the setting was not deleted.");
			} elseif (count($emails)>0) {
				output("`\$All done, old settings put into the new table with default reason.`n`nEmails: %s`n`n",implode(", ",$emails));
			} else {
				output("`4No new email addresses were found.`n`n");
			}
			break;
	
		case "addsave":
		
			$email=rawurldecode(httppost('email'));
			$email=blocker_entry($email); // a full address is salted and hashed
			// Bound as it was stored before (httppost() already adds slashes; the old
			// extra addslashes() only undid itself in the SQL string).
			$reason=(string)httppost('reason');
			$affected=\Lotgd\MySQL\Database::getDoctrineConnection()->executeStatement(
				"INSERT IGNORE INTO ".$table_emails." (emailaddress,reason) VALUES (:email,:reason)",
				array('email'=>$email,'reason'=>$reason)
			);
			invalidatedatacache("blocker_blockedmails");
			if ($affected>0) {
				output("%s inserted...`n`n",$email);
			} else {
				output("`\$Error for %s, no row affected!",$email);
			}
			break;
	
		case "delsave":
			// The list links to the entry as it is stored, hashed or not.
			$email=stripslashes((string)httpget('email'));
			$reason=(string)httppost('reason');

			if (httppost('delete')) {
				$affected=\Lotgd\MySQL\Database::getDoctrineConnection()->executeStatement(
					"DELETE FROM ".$table_emails." WHERE emailaddress=:email",
					array('email'=>$email)
				);
				invalidatedatacache("blocker_blockedmails");
				if ($affected>0) {
					output("%s removed...`n`n",$email);
				} else {
					output("`\$Error for %s, no row affected!",$email);
				}
				break;
			}
				
		
			// Bound as it was stored before (httppost() already adds slashes).
			$affected=\Lotgd\MySQL\Database::getDoctrineConnection()->executeStatement(
				"UPDATE ".$table_emails." SET reason=:reason WHERE emailaddress=:email",
				array('reason'=>$reason,'email'=>$email)
			);
			if ($affected>0) {
				output("%s has a new reason now...`n`n",$email);
			} else {
				output("`\$Error changing reason for %s, no row affected!",$email);
			}
			break;
		default:
	}
	
	switch ($op) {

		case "hashconvert":
			$count = 0;
			//fetch them to sort the directory 
			$sql = "SELECT * FROM ".$table_emails;
			$result=db_query($sql);
			$totalcount = db_num_rows($result);
			while ($row=db_fetch_assoc($result)){
				$email_acc=$row['emailaddress'];
				if (strcasecmp(blocker_entry($email_acc),trim($email_acc))==0) {
					continue; //already hashed and salted, or only a part of an address
				} else {
					//found one hit, now count up and convert if necessary
					if ($convert==1) {
						//convert this one
						$conn=\Lotgd\MySQL\Database::getDoctrineConnection();
						$conn->executeStatement(
							"UPDATE IGNORE ".$table_emails." SET emailaddress=:hash WHERE emailaddress=:email",
							array('hash'=>blocker_entry($email_acc),'email'=>$email_acc)
						);
						// Left over only when the hashed entry exists already.
						$conn->executeStatement("DELETE FROM ".$table_emails." WHERE emailaddress=:email",array('email'=>$email_acc));
					}
					$count++;
				}
			}

			if ($convert==1) {
				invalidatedatacache("blocker_blockedmails");
				output("`q%s Chars saved in total. `n`x%s Chars have been converted.`n`n",$totalcount,$count);
			} else {
				output("`q%s Chars saved in total. `n`2%s Chars have `\$NO SALTED PASSWORD HASH`2 and should be converted now.`n`n",$totalcount,$count);
			}
			if ($count>0 && $convert!=1) {
				// we need to convert
				output("`\$In case you choose to convert, we advise to backup your data first in case something goes awry during this!!!`n`n");
				blocker_action("runmodule.php?module=blocker&op=hashconvert&convert=1",translate_inline("Convert now"));
			} else {
				output("`xNo conversion necessary. All emails are salted and hashed.");
			}	

			break;

		case "legacyfill":
			output("Put the email addresses of the old setting into the table?`n`n");
			blocker_action("runmodule.php?module=blocker&subop=legacyfill",translate_inline("Legacyfill"));
			break;

		case "add":	
			output("Add a new email to the blocklist:`n`n");

			rawoutput("<form action='runmodule.php?module=blocker&subop=addsave' method='POST'>");
			addnav("","runmodule.php?module=blocker&subop=addsave");
			$data = array(
				"email"=>"Emailaddress or part of one (gmail.com) to block,text",
				"reason"=>"Reason,textarea"
				);
			$current = array(
				"email"=>"",
				"reason"=>"Pissed me off",

				);
				
			$layout = showform($data,$current);
			$save = translate_inline("Save");
			rawoutput("</form>");
			break;	
	
		default:
		
		output("`c`tOverview of blocked user mails including notes");
		$sql="SELECT * FROM $table_emails ORDER BY emailaddress ASC";
		$result=db_query($sql);
		
		$emailaddress=translate_inline("Email Address");
		$reason=translate_inline("Reason");
		$submit=translate_inline("Submit");
		$delete=translate_inline("Delete");
		
		rawoutput("<table>");
		rawoutput("<tr class='trhead'><td>$emailaddress</td><td>$reason</td></tr>");
		$i=0;
		while ($row=db_fetch_assoc($result)) {
			$i=!$i;
			$class=($i?"trlight":"trdark");
			rawoutput("<tr class='$class'><td>");
			rawoutput(htmlspecialchars((string)$row['emailaddress'], ENT_QUOTES));
			rawoutput("</td><td>");
			rawoutput("<form action='runmodule.php?module=blocker&subop=delsave&email=".rawurlencode($row['emailaddress'])."' method='POST'>");
			if (method_exists(Forms::class, 'csrfField')) rawoutput(Forms::csrfField());
			addnav("","runmodule.php?module=blocker&subop=delsave&email=".rawurlencode($row['emailaddress']));
			rawoutput("<textarea name='reason' cols='40' rows='2'>");
			rawoutput(htmlspecialchars(stripslashes((string)$row['reason']), ENT_QUOTES));
			rawoutput("</textarea><br/><input type='submit' name='delete' class='button' value='$delete'>&nbsp;&nbsp;&nbsp;<input type='submit' class='button' value='$submit'></form>");
			rawoutput("</td></tr>");
		}
		rawoutput("</table>");
		output_notl("`c");
	}
	
	page_footer();
?>
