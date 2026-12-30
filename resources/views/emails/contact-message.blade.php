<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, sans-serif; color: #17252a; line-height: 1.6;">
    <h1 style="font-size: 22px;">New Kima Care message</h1>
    <p><strong>Subject:</strong> {{ $message['subjectLabel'] }}</p>
    <p><strong>From:</strong> {{ $message['name'] }} &lt;{{ $message['email'] }}&gt;</p>
    @if ($message['phone'])
        <p><strong>Phone / WhatsApp:</strong> {{ $message['phone'] }}</p>
    @endif
    @if ($message['order'])
        <p><strong>Order number:</strong> {{ $message['order'] }}</p>
    @endif
    <hr>
    <p style="white-space: pre-wrap;">{{ $message['message'] }}</p>
</body>
</html>
