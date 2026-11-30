<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-header" content="<?= esc(csrf_header()) ?>">
<meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
<title><?= esc(($title ?? '') !== '' ? $title . ' – ' : '') ?>C360 MRP Transfer Planner</title>
<script>try{var t=localStorage.getItem("c360-theme");if(t)document.documentElement.dataset.theme=t;}catch(e){}</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
