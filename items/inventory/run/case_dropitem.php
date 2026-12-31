<?php
use Lotgd\Forms;

// The module overrides forced navigation, so these rules repeat those of the drop
// link in show_inventory(): your own droppable items, or anyone's as a user editor.
global $session;
$id = (int)httpget('id');
$user = (int)httpget('user');
$own = (int)$session['user']['acctid'];
if ($user <= 0) $user = $own;
if ($session['user']['superuser'] & SU_EDIT_USERS) {
	$allowed = true;
} else {
	$item = get_item($id);
	$allowed = $user === $own
		&& is_array($item) && !empty($item['droppable'])
		&& get_module_setting("droppable", "inventory");
}
// Only the posted button with its token drops anything, never a link; older cores have only the link.
if ($allowed && method_exists(Forms::class, 'postButton') && Forms::isUnverifiedRequest()) $allowed = false;
if ($allowed) remove_item($id, 1, $user);
// Back to a page of the game only, never to another site.
$return = (string)httpget('return');
$slash = strrpos($return, "/");
if ($slash !== false) $return = substr($return, $slash + 1);
if (!preg_match('/^[a-z0-9_]+\.php(\?|$)/i', $return)) $return = "village.php";
redirect($return);
?>
