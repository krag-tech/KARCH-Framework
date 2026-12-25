$app->form('/login', 'login')->guard('guest');
$app->form('/register', 'register')->guard('guest');
$app->form('/password', 'password')->guard('login');
$app->post('/logout', 'logout');
