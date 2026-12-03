<?php

declare(strict_types=1);

namespace Modules\CoreAdmin\Controllers;

use Core\Controller;
use Core\Exceptions\HttpException;
use Core\Response;
use Core\Session;
use Modules\CoreAdmin\Services\RolePermissionService;

final class RoleController extends Controller
{
    public function index(): Response
    {
        $this->authorize('core.roles.read_all');
        $roles = RolePermissionService::matrixRoles();
        $selectedRoleId = (int) ($this->request->query('role_id') ?: 0);
        if (!in_array($selectedRoleId, array_map('intval', array_column($roles, 'id')), true)) {
            $selectedRoleId = (int) ($roles[0]['id'] ?? 0);
        }
        return $this->view('core_admin::roles/matrix', [
            'title' => 'จัดการสิทธิ์บทบาท (Role Matrix)',
            'roles' => $roles,
            'grouped' => RolePermissionService::groupedPermissions(),
            'selectedRoleId' => $selectedRoleId,
        ]);
    }

    public function updateMatrix(string $id): Response
    {
        $this->authorize('core.roles.update_all');
        $roleId = (int) $id;
        $rawPerms = $this->request->input('permissions', []);
        $permIds = is_array($rawPerms) ? array_map('intval', $rawPerms) : [];

        RolePermissionService::updateMatrix($roleId, $permIds);
        Session::flash('success', 'บันทึกสิทธิ์ของบทบาทเรียบร้อยแล้ว');
        return $this->redirect('/roles?role_id=' . $roleId);
    }
}