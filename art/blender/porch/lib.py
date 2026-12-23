"""Shared Blender helpers: scene reset, toy materials, rounded primitives, camera, light."""
import bpy, math
from mathutils import Vector


def reset():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    return bpy.context.scene


def hexc(h):
    h = h.lstrip('#')
    c = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    return tuple(((x + 0.055) / 1.055) ** 2.4 if x > 0.04045 else x / 12.92 for x in c)


def mat(name, color, rough=0.55, sss=0.0, metal=0.0, emit=0.0):
    if isinstance(color, str):
        color = hexc(color)
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    b = m.node_tree.nodes['Principled BSDF']
    b.inputs['Base Color'].default_value = (*color, 1)
    b.inputs['Roughness'].default_value = rough
    b.inputs['Metallic'].default_value = metal
    if emit:
        b.inputs['Emission Color'].default_value = (*color, 1)
        b.inputs['Emission Strength'].default_value = emit
    if sss:
        b.inputs['Subsurface Weight'].default_value = sss
        b.inputs['Subsurface Radius'].default_value = (0.3, 0.15, 0.1)
        b.inputs['Subsurface Scale'].default_value = 0.05
    return m


def banded(name, base, band, scale=0.55, direction='Z', width=0.45, distortion=1.2):
    """Soft stripes (tabby) driven by object coordinates."""
    m = mat(name, base, 0.6, sss=0.12)
    nt = m.node_tree
    b = nt.nodes['Principled BSDF']
    tc = nt.nodes.new('ShaderNodeTexCoord')
    wv = nt.nodes.new('ShaderNodeTexWave')
    wv.wave_type = 'BANDS'
    wv.bands_direction = direction
    wv.inputs['Scale'].default_value = scale
    wv.inputs['Distortion'].default_value = distortion
    cr = nt.nodes.new('ShaderNodeValToRGB')
    cr.color_ramp.interpolation = 'EASE'
    e = cr.color_ramp.elements
    e[0].position = 0.15; e[0].color = (*hexc(band), 1)
    e[1].position = width; e[1].color = (*hexc(base), 1)
    nt.links.new(tc.outputs['Object'], wv.inputs['Vector'])
    nt.links.new(wv.outputs['Fac'], cr.inputs['Fac'])
    nt.links.new(cr.outputs['Color'], b.inputs['Base Color'])
    return m


def spotted(name, base, spot, scale=3.0, amount=0.55):
    """Soft patches (calico / spotted) from noise."""
    m = mat(name, base, 0.6, sss=0.12)
    nt = m.node_tree
    b = nt.nodes['Principled BSDF']
    tc = nt.nodes.new('ShaderNodeTexCoord')
    nz = nt.nodes.new('ShaderNodeTexNoise')
    nz.inputs['Scale'].default_value = scale
    nz.inputs['Detail'].default_value = 1.0
    cr = nt.nodes.new('ShaderNodeValToRGB')
    cr.color_ramp.interpolation = 'EASE'
    e = cr.color_ramp.elements
    e[0].position = amount - 0.03; e[0].color = (*hexc(base), 1)
    e[1].position = amount + 0.03; e[1].color = (*hexc(spot), 1)
    nt.links.new(tc.outputs['Generated'], nz.inputs['Vector'])
    nt.links.new(nz.outputs['Fac'], cr.inputs['Fac'])
    nt.links.new(cr.outputs['Color'], b.inputs['Base Color'])
    return m


def _smooth(o, bevel=0.0, seg=3):
    for p in o.data.polygons:
        p.use_smooth = True
    if bevel:
        m = o.modifiers.new('bev', 'BEVEL'); m.width = bevel; m.segments = seg; m.limit_method = 'ANGLE'
    return o


def _finish(o, name, m):
    o.name = name
    o.data.materials.append(m)
    return o


def sphere(name, loc, scale, m, rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_uv_sphere_add(segments=40, ring_count=20, location=loc, rotation=rot)
    o = bpy.context.object; o.scale = scale
    return _finish(_smooth(o), name, m)


def box(name, loc, size, m, bevel=0.03, rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_cube_add(location=loc, rotation=rot)
    o = bpy.context.object; o.scale = (size[0] / 2, size[1] / 2, size[2] / 2)
    bpy.ops.object.transform_apply(scale=True)
    return _finish(_smooth(o, bevel), name, m)


def cyl(name, loc, r, d, m, bevel=0.02, verts=40, rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_cylinder_add(vertices=verts, radius=r, depth=d, location=loc, rotation=rot)
    return _finish(_smooth(bpy.context.object, bevel), name, m)


def cone(name, loc, r1, d, m, rot=(0, 0, 0), tip=0.15):
    bpy.ops.mesh.primitive_cone_add(vertices=32, radius1=r1, radius2=r1 * tip, depth=d, location=loc, rotation=rot)
    return _finish(_smooth(bpy.context.object, 0.02), name, m)


def torus(name, loc, R, r, m, scale=(1, 1, 1), rot=(0, 0, 0)):
    bpy.ops.mesh.primitive_torus_add(major_radius=R, minor_radius=r, major_segments=40, minor_segments=16, location=loc, rotation=rot)
    o = bpy.context.object; o.scale = scale
    return _finish(_smooth(o), name, m)


def capsule(name, a, b, r, m):
    """Rounded limb from point a to point b."""
    a, b = Vector(a), Vector(b)
    d = b - a
    mid = (a + b) / 2
    bpy.ops.mesh.primitive_cylinder_add(vertices=24, radius=r, depth=max(d.length, 1e-4), location=mid)
    o = bpy.context.object
    o.rotation_mode = 'QUATERNION'
    o.rotation_quaternion = Vector((0, 0, 1)).rotation_difference(d.normalized())
    _finish(_smooth(o), name, m)
    caps = [sphere(name + '_capA', a, (r, r, r), m), sphere(name + '_capB', b, (r, r, r), m)]
    return [o] + caps


def tube(name, pts, r, m, closed=False):
    cu = bpy.data.curves.new(name, 'CURVE'); cu.dimensions = '3D'; cu.bevel_depth = r; cu.bevel_resolution = 6
    sp = cu.splines.new('BEZIER'); sp.bezier_points.add(len(pts) - 1)
    for bp, p in zip(sp.bezier_points, pts):
        bp.co = p; bp.handle_left_type = bp.handle_right_type = 'AUTO'
    sp.use_cyclic_u = closed
    cu.use_fill_caps = True
    o = bpy.data.objects.new(name, cu); bpy.context.collection.objects.link(o); o.data.materials.append(m)
    return o


ISO_ROT = (math.radians(60), 0, math.radians(45))


def iso_camera(scene, target, ortho_scale):
    bpy.ops.object.camera_add()
    cam = bpy.context.object
    scene.camera = cam
    cam.data.type = 'ORTHO'
    cam.data.ortho_scale = ortho_scale
    cam.rotation_euler = ISO_ROT
    d = cam.rotation_euler.to_matrix() @ Vector((0, 0, -1))
    cam.location = Vector(target) - d * 20
    return cam


def golden_light(scene):
    bpy.ops.object.light_add(type='SUN', rotation=(math.radians(50), math.radians(10), math.radians(-35)))
    sun = bpy.context.object
    sun.data.energy = 3.2; sun.data.angle = math.radians(8); sun.data.color = (1.0, 0.86, 0.68)
    w = bpy.data.worlds.new('w'); scene.world = w; w.use_nodes = True
    w.node_tree.nodes['Background'].inputs['Color'].default_value = (*hexc('#bcd3ea'), 1)
    w.node_tree.nodes['Background'].inputs['Strength'].default_value = 0.9
    return sun


def render_settings(scene, res, samples):
    scene.render.engine = 'CYCLES'
    scene.cycles.device = 'CPU'
    scene.cycles.samples = samples
    scene.cycles.use_denoising = True
    scene.render.film_transparent = True
    scene.render.image_settings.file_format = 'PNG'
    scene.render.image_settings.color_mode = 'RGBA'
    scene.render.resolution_x = scene.render.resolution_y = res
    scene.view_settings.view_transform = 'AgX'
    scene.view_settings.look = 'AgX - Medium High Contrast'
