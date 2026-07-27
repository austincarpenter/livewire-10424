<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Livewire #10424 repro</title>
</head>
<body>
    <p>First click of the + button in any 10-second window returns a zero-byte 200 from the server (simulating iOS Safari 18+ dead keep-alive reuse). Expected bug: blank full-screen modal + console parse error.</p>

    <livewire:counter />
</body>
</html>
