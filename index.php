<?php
session_start();

// Temporary authentication for local testing only.
if (
    in_array(
        $_SERVER['REMOTE_ADDR'] ?? '',
        ['127.0.0.1', '::1'],
        true
    )
) {
    $_SESSION['user_id'] = 'local_test_user';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Premium Editor — Modern workspace</title>
    <link rel="stylesheet" href="premium-editor.css">
    
</head>

<body>
    <main class="box">
        <div class="eyebrow">CONTENT WORKSPACE</div>
        <h1 class="title">Content editor</h1>
        <p class="intro">Write, format and preview your content in one place.</p><textarea
            id="editor"><h1>Welcome to your workspace</h1><p>Start writing your content here. Use the toolbar to format text, insert links, images and tables.</p><p>Open More tools for advanced formatting and document actions.</p></textarea>
    </main>
    <script src="premium-editor.js"></script>
    <script src="editor-init.js"></script>
</body>

</html>