import { Button } from '@wordpress/components';

function Sidebar({ currentPage, setCurrentPage }) {

	const menuItems = [
		{ id: 'snippets', label: 'Snippets' },
		{ id: 'components', label: 'Components' },
		{ id: 'settings', label: 'Settings' },
	];

	return (
		<aside className="faw-sidebar">

			{menuItems.map((item) => (
				<Button
					key={item.id}
					variant={currentPage === item.id ? 'primary' : 'tertiary'}
					onClick={() => setCurrentPage(item.id)}
				>
					{item.label}
				</Button>
			))}

		</aside>
	);
}

export default Sidebar;