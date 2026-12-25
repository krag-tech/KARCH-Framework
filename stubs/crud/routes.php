$app->get('/__TABLE__', '__TABLE__/list')->guard('login');
$app->form('/__TABLE__/new', '__TABLE__/form')->guard('login');
$app->form('/__TABLE__/{id:int}/edit', '__TABLE__/form')->guard('login');
$app->post('/__TABLE__/{id:int}/delete', '__TABLE__/delete')->guard('login');
