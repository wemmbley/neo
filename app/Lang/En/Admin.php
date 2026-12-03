<?php

# Переводы приложения: __('admin.users.label'). Ключи используются в ресурсах, виджетах и дашборде админки.
return [
    'groups' => [
        'protection' => 'Security',
    ],
    'users' => [
        'email_changed' => 'Email changed. Please sign in again with the new address.',
        'label' => 'User',
        'plural' => 'Users',
        'account' => 'Account',
        'password' => 'Password',
        'password_help' => 'Leave empty when editing to keep it unchanged.',
        'verified' => 'Verified',
        'verified_help' => 'Checking sets the email verification time, unchecking clears it.',
        'access' => 'Access',
        'roles' => 'Roles',
        'roles_help' => 'A role’s permissions apply to the user as a whole.',
        'permissions' => 'User permissions',
        'permissions_help' => 'Extra permissions for this user only, on top of the permissions of their roles.',
        'created' => 'Created',
    ],
    'roles' => [
        'label' => 'Role',
        'plural' => 'Roles',
        'name' => 'Name',
        'permissions' => 'Permissions',
        'permissions_help' => 'All permissions on the left, this role’s permissions on the right. Double-click moves a permission.',
    ],
    'permissions' => [
        'label' => 'Permission group',
        'plural' => 'Permissions',
        'group' => 'Group',
        'actions' => 'Actions',
        'group_help' => 'For example: user, role, monitoring. Permissions are named “group.action”: user.read.',
        'actions_help' => 'Type an action and press Enter or comma. Double-click renames, × removes.',
        'taken' => 'A group with this name already exists.',
        'bad_action' => 'Only latin letters, digits, _, * and - are allowed.',
        'need_action' => 'Add at least one action.',
    ],
    'widgets' => [
        'total_users' => 'Total users',
        'new_users' => 'New users',
    ],
    'range' => [
        'half_year' => 'Half a year',
    ],
];
