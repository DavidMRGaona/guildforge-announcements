import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { trackUsage } from '@/utils/analytics';
import AnnouncementBanner from '../../resources/js/components/AnnouncementBanner.vue';
import type { Announcement } from '../../resources/js/types/announcement';

vi.mock('@/utils/analytics', () => ({ trackUsage: vi.fn() }));

function announcement(id: string, overrides: Partial<Announcement> = {}): Announcement {
    return {
        id,
        title: `Anuncio ${id}`,
        content: '<p>Contenido</p>',
        priority: 5,
        is_dismissible: true,
        position: 'before-header',
        ...overrides,
    } as Announcement;
}

function mountBanner(announcements: Announcement[]): ReturnType<typeof mount> {
    return mount(AnnouncementBanner, {
        props: { announcements, settings: { auto_rotate: false } },
        global: { stubs: { Transition: false } },
    });
}

describe('AnnouncementBanner accessible names', () => {
    it('names the arrows, the close button and every dot', () => {
        const wrapper = mountBanner([announcement('a'), announcement('b'), announcement('c')]);

        const labels = wrapper.findAll('button').map((button) => button.attributes('aria-label'));

        expect(labels).toEqual([
            'Anuncio anterior',
            'Anuncio siguiente',
            'Cerrar anuncios',
            'Ir al anuncio 1',
            'Ir al anuncio 2',
            'Ir al anuncio 3',
        ]);
    });

    it('has no unnamed button with a single announcement', () => {
        const wrapper = mountBanner([announcement('a')]);

        const labels = wrapper.findAll('button').map((button) => button.attributes('aria-label'));

        expect(labels).toEqual(['Cerrar anuncios']);
    });
});

const originalSessionStorage = Object.getOwnPropertyDescriptor(window, 'sessionStorage');

function replaceSessionStorage(storage: Pick<Storage, 'getItem' | 'setItem'>): void {
    Object.defineProperty(window, 'sessionStorage', { value: storage, configurable: true });
}

function restoreSessionStorage(): void {
    if (originalSessionStorage) {
        Object.defineProperty(window, 'sessionStorage', originalSessionStorage);
    } else {
        // The browser's own storage is not an own property of the window: drop the replacement
        Reflect.deleteProperty(window, 'sessionStorage');
    }
}

describe('AnnouncementBanner usage', () => {
    beforeEach(() => {
        vi.mocked(trackUsage).mockClear();
        window.sessionStorage.clear();
        window.localStorage.clear();
        vi.useRealTimers();
    });

    afterEach(() => {
        restoreSessionStorage();
        vi.useRealTimers();
    });

    it('sends the placement once per announcement, never its id', () => {
        mountBanner([announcement('a')]);

        expect(trackUsage).toHaveBeenCalledTimes(1);
        expect(trackUsage).toHaveBeenCalledWith('announcements.announcement.viewed', {
            placement: 'before-header',
        });
    });

    it('takes the placement from the slot it is drawn in', () => {
        const wrapper = mount(AnnouncementBanner, {
            props: {
                announcements: [announcement('a', { position: 'after-footer' })],
                slotPosition: 'after-footer',
                settings: { auto_rotate: false },
            },
            global: { stubs: { Transition: false } },
        });

        expect(wrapper.exists()).toBe(true);
        expect(trackUsage).toHaveBeenCalledWith('announcements.announcement.viewed', {
            placement: 'after-footer',
        });
    });

    it('does not count again an announcement already counted in this tab', () => {
        mountBanner([announcement('a')]);
        mountBanner([announcement('a')]);

        expect(trackUsage).toHaveBeenCalledTimes(1);
    });

    it('counts the next announcement of a rotation once and not the one it comes back to', async () => {
        const wrapper = mountBanner([announcement('a'), announcement('b')]);
        expect(trackUsage).toHaveBeenCalledTimes(1);

        await wrapper.get('[aria-label="Anuncio siguiente"]').trigger('click');
        expect(trackUsage).toHaveBeenCalledTimes(2);

        await wrapper.get('[aria-label="Anuncio siguiente"]').trigger('click');
        await wrapper.get('[aria-label="Anuncio siguiente"]').trigger('click');
        expect(trackUsage).toHaveBeenCalledTimes(2);
    });

    it('sends nothing with the banner turned off', () => {
        mount(AnnouncementBanner, {
            props: { announcements: [announcement('a')], settings: { show_banner: false } },
            global: { stubs: { Transition: false } },
        });

        expect(trackUsage).not.toHaveBeenCalled();
    });

    it('sends nothing when there is nothing to draw', () => {
        mountBanner([]);
        mountBanner([announcement('p', { format: 'popup' })]);
        mountBanner([announcement('o', { position: 'after-footer' })]);

        expect(trackUsage).not.toHaveBeenCalled();
    });

    it('sends nothing when the storage of the tab cannot be read', () => {
        replaceSessionStorage({
            getItem: () => {
                throw new Error('blocked');
            },
            setItem: () => undefined,
        });

        mountBanner([announcement('a')]);

        expect(trackUsage).not.toHaveBeenCalled();
    });

    it('sends nothing when the storage of the tab cannot be written', () => {
        replaceSessionStorage({
            getItem: () => null,
            setItem: () => {
                throw new Error('full');
            },
        });

        mountBanner([announcement('a')]);

        expect(trackUsage).not.toHaveBeenCalled();
    });

    it('sends the placement when the banner is closed', async () => {
        const wrapper = mountBanner([announcement('a')]);
        vi.mocked(trackUsage).mockClear();

        await wrapper.get('[aria-label="Cerrar anuncios"]').trigger('click');

        expect(trackUsage).toHaveBeenCalledTimes(1);
        expect(trackUsage).toHaveBeenCalledWith('announcements.banner.dismissed', {
            placement: 'before-header',
        });
    });

    it('counts an announcement once even when two banners in different slots share the tab', () => {
        const list = [
            announcement('a', { position: 'before-header' }),
            announcement('b', { position: 'after-footer' }),
        ];
        const props = { announcements: list, settings: { auto_rotate: false } };
        const global = { stubs: { Transition: false } };

        mount(AnnouncementBanner, { props: { ...props, slotPosition: 'before-header' }, global });
        mount(AnnouncementBanner, { props: { ...props, slotPosition: 'after-footer' }, global });
        mount(AnnouncementBanner, { props: { ...props, slotPosition: 'before-header' }, global });

        expect(trackUsage).toHaveBeenCalledTimes(2);
        expect(trackUsage).toHaveBeenCalledWith('announcements.announcement.viewed', {
            placement: 'before-header',
        });
        expect(trackUsage).toHaveBeenCalledWith('announcements.announcement.viewed', {
            placement: 'after-footer',
        });
    });

    it('sends the dismissal once per announcement closed', async () => {
        const wrapper = mountBanner([announcement('a'), announcement('b')]);
        const dismissals = (): number =>
            vi
                .mocked(trackUsage)
                .mock.calls.filter(([name]) => name === 'announcements.banner.dismissed').length;

        await wrapper.get('[aria-label="Cerrar anuncios"]').trigger('click');
        expect(dismissals()).toBe(1);

        await wrapper.get('[aria-label="Cerrar anuncios"]').trigger('click');
        expect(dismissals()).toBe(2);
    });
});
