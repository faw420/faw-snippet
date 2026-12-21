import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

import ListItem from '../../components/list_item';


function ComponentsList() {
	const [isLoading, setIsLoading] = useState(true);
	const [snippetsList, setSnippetsList] = useState([]);
	useEffect(() => {
		const fetchSnippets = async () => {
			try {
				const response = await apiFetch({
					path: '/faw-snippet/v1/snippets'
				});

				setSnippetsList(response.items);
			} catch (error) {
				console.error('Failed to fetch snippets:', error);
			} finally {
				setIsLoading(false);
			}
		};

		fetchSnippets();
	}, []);

	return (
		<ul style={{
			display: 'flex',
			flexDirection: 'column',
			rowGap: 0,
		}}>
			{isLoading
				? <h2>Loading...</h2>
				: snippetsList.map((item) => (
					<ListItem key={item.id} item={item} />
				))}
		</ul>
	);
}

export default ComponentsList;